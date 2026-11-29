<?php

namespace ErnestDefoe\Calendar\Api\Controller;

use ErnestDefoe\Calendar\EventCategory;
use Flarum\Foundation\ValidationException;
use Flarum\Http\RequestUtil;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * POST /api/calendar/categories            create
 * PATCH /api/calendar/categories/{id}      update
 * Admin only.
 */
class SaveCategoryController implements RequestHandlerInterface
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $id = Arr::get($request->getAttributes(), 'routeParameters.id');
        $attrs = (array) Arr::get((array) $request->getParsedBody(), 'data.attributes', []);

        $category = $id ? EventCategory::query()->findOrFail((int) $id) : new EventCategory();

        if (array_key_exists('name', $attrs) || ! $id) {
            $name = trim((string) ($attrs['name'] ?? ''));
            if ($name === '') {
                throw new ValidationException(['name' => $this->translator->trans('ernestdefoe-calendar.api.category_name_required')]);
            }
            $category->name = mb_substr($name, 0, 100);
        }
        if (array_key_exists('color', $attrs)) {
            $color = (string) $attrs['color'];
            $category->color = preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) ? $color : '#3b5bdb';
        }
        if (array_key_exists('rsvp', $attrs)) {
            $category->rsvp_enabled = (bool) $attrs['rsvp'];
        }
        foreach (['goingLabel' => 'going_label', 'interestedLabel' => 'interested_label'] as $key => $column) {
            if (array_key_exists($key, $attrs)) {
                $label = trim((string) $attrs[$key]);
                $category->$column = $label === '' ? null : mb_substr($label, 0, 50);
            }
        }
        if (array_key_exists('position', $attrs)) {
            $category->position = (int) $attrs['position'];
        }

        if (! $category->slug || array_key_exists('name', $attrs)) {
            $category->slug = self::uniqueSlug($category->name, $category->id);
        }

        // uniqueSlug is check-then-insert; under concurrency two requests can
        // collide on the unique index. Retry with a fresh suffix instead of 500.
        $baseSlug = $category->slug;
        for ($attempt = 0; ; $attempt++) {
            try {
                $category->save();
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
                $category->slug = $baseSlug.'-'.Str::lower(Str::random(5));
            }
        }

        return new JsonResponse(['data' => $category->toPayload()], $id ? 200 : 201);
    }

    private static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $i = 2;
        while (EventCategory::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
