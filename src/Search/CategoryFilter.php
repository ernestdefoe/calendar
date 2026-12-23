<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Search;

use ErnestDefoe\Calendar\EventCategory;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[category]=<slug>`: only events in that category.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class CategoryFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'category';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $ids = EventCategory::query()->whereIn('slug', $this->asStringArray($value))->pluck('id')->all();

        $state->getQuery()->where(function ($query) use ($ids, $negate) {
            $query->whereIn('calendar_events.category_id', $ids, 'and', $negate);
            // An event with no category isn't in the one left out.
            if ($negate) {
                $query->orWhereNull('calendar_events.category_id');
            }
        });
    }
}
