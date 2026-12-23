<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Search;

use ErnestDefoe\Calendar\Event;
use Flarum\Search\AbstractFulltextFilter;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\SearchState;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Matches events on title, description and place: every word has to appear,
 * and a word counts from its first letters, so results come as you type.
 *
 * MySQL, MariaDB and PostgreSQL use the full-text indexes this extension adds.
 * LIKE is only used where core's own discussion search uses it too: on SQLite,
 * and in CJK mode, whose text has no word boundaries to index.
 *
 * @extends AbstractFulltextFilter<DatabaseSearchState>
 */
class FulltextFilter extends AbstractFulltextFilter
{
    private const MAX_WORDS = 8;

    /**
     * InnoDB never indexes these, nor words under three letters, so a query
     * that required one would find nothing.
     */
    private const INNODB_STOPWORDS = ['about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    /**
     * The words of a search: letters, digits and underscores only, so nothing
     * is left that a full-text query would read as an operator.
     *
     * @return list<string>
     */
    public static function words(string $value): array
    {
        $words = preg_split('/[^\p{L}\p{N}\p{M}_]+/u', mb_strtolower($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * MySQL and MariaDB only, for searches the full-text index can't answer.
     *
     * @param Builder<Event> $query
     */
    public static function titleStartsWith(Builder $query, string $text): void
    {
        $query->where('calendar_events.title', 'like', addcslashes($text, '%_\\').'%');
    }

    public function search(SearchState $state, string $value): void
    {
        $query = $state->getQuery();
        $words = self::words($value);

        if (! $words) {
            $query->whereRaw('1 = 0');

            return;
        }

        // A place the admin has switched off is hidden, so it can't be found by either.
        $columns = ['calendar_events.title', 'calendar_events.description'];
        if (Event::locationEnabled()) {
            $columns[] = 'calendar_events.location';
        }

        $driver = $this->settings->get('search_cjk_mode') ? 'like' : $query->getConnection()->getDriverName();

        match ($driver) {
            'mysql', 'mariadb' => $this->mysql($query, $columns, $words),
            'pgsql' => $this->pgsql($query, $columns, $words),
            default => $this->like($query, $columns, $words),
        };
    }

    /**
     * @param Builder<Event> $query
     * @param list<string> $columns
     * @param list<string> $words
     */
    private function mysql(Builder $query, array $columns, array $words): void
    {
        $indexed = array_filter($words, fn (string $word) => mb_strlen($word) > 2 && ! in_array($word, self::INNODB_STOPWORDS, true));

        // Only short or common words ("co-op"): titles that start with the first.
        if (! $indexed) {
            self::titleStartsWith($query, $words[0]);

            return;
        }

        $match = implode(', ', array_map(fn (string $column) => $query->getGrammar()->wrap($column), $columns));
        $against = implode(' ', array_map(fn (string $word) => '+'.$word.'*', $indexed));

        $query->whereRaw("MATCH($match) AGAINST (? IN BOOLEAN MODE)", [$against]);
    }

    /**
     * @param Builder<Event> $query
     * @param list<string> $columns
     * @param list<string> $words
     */
    private function pgsql(Builder $query, array $columns, array $words): void
    {
        $config = $this->settings->get('pgsql_search_configuration');
        // The same expression as the migration's index, or it isn't used.
        $document = implode(" || ' ' || ", array_map(fn (string $column) => 'coalesce('.$query->getGrammar()->wrap($column).", '')", $columns));

        $query->whereRaw(
            "to_tsvector(?::regconfig, $document) @@ to_tsquery(?::regconfig, ?)",
            [$config, $config, implode(' & ', array_map(fn (string $word) => $word.':*', $words))]
        );
    }

    /**
     * @param Builder<Event> $query
     * @param list<string> $columns
     * @param list<string> $words
     */
    private function like(Builder $query, array $columns, array $words): void
    {
        foreach ($words as $word) {
            $query->where(function (Builder $any) use ($columns, $word) {
                foreach ($columns as $column) {
                    $any->orWhereLike($column, '%'.$word.'%'); // standards-ok: SQLite and CJK mode only, where core's search does the same
                }
            });
        }
    }
}
