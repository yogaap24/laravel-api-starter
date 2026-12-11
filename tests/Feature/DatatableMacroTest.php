<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Tests\Feature;

use Kindharika\ApiStarter\Support\DatatableFilter;
use Kindharika\ApiStarter\Tests\Fixtures\Author;
use Kindharika\ApiStarter\Tests\Fixtures\Company;
use Kindharika\ApiStarter\Tests\Fixtures\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class DatatableMacroTest extends DatatableTestCase
{
    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function validRequests(): iterable
    {
        $all = ['Gamma', 'Beta', 'Alpha'];

        yield 'defaults to newest first' => [[], $all];
        yield 'search' => [['search_columns' => 'title', 'search_key' => 'alp'], ['Alpha']];
        yield 'search matches any column' => [['search_columns' => 'title, status', 'search_key' => 'l'], ['Beta', 'Alpha']];
        yield 'search escapes wildcards' => [['search_columns' => 'title', 'search_key' => '%'], []];
        yield 'search without a key ignores its columns' => [['search_columns' => 'truncate.x'], $all];
        yield 'search skips blank columns' => [['search_columns' => ' , ', 'search_key' => 'alp'], $all];
        yield 'search on a relation' => [['search_columns' => 'author.name', 'search_key' => 'bo'], ['Gamma', 'Beta']];
        yield 'search on own column or relation' => [['search_columns' => 'title,author.name', 'search_key' => 'ann'], ['Alpha']];
        yield 'search on a nested relation' => [['search_columns' => 'author.company.name', 'search_key' => 'acm'], ['Alpha']];
        yield 'filter' => [['filter_columns' => 'status', 'filter_keys' => 'live'], ['Beta']];
        yield 'filter combines columns with and' => [['filter_columns' => 'status,title', 'filter_keys' => 'live,Alpha'], []];
        yield 'filter by several values' => [['filter_columns' => 'status', 'filter_keys' => 'live|draft'], ['Beta', 'Alpha']];
        yield 'filter by null' => [['filter_columns' => 'status', 'filter_keys' => 'null'], ['Gamma']];
        yield 'filter without a matching key is skipped' => [['filter_columns' => 'status,truncate.x', 'filter_keys' => 'live'], ['Beta']];
        yield 'filter on a relation' => [['filter_columns' => 'author.name', 'filter_keys' => 'Ann'], ['Alpha']];
        yield 'filter on a relation by several values' => [['filter_columns' => 'author.name', 'filter_keys' => 'Ann|Bob'], $all];
        yield 'filter on a nested relation' => [['filter_columns' => 'author.company.name', 'filter_keys' => 'Globex'], ['Gamma', 'Beta']];
        yield 'filter on a snake_case relation' => [['filter_columns' => 'co_author.name', 'filter_keys' => 'Ann'], ['Beta']];
        yield 'filter on a self relation' => [['filter_columns' => 'parent.title', 'filter_keys' => 'Alpha'], ['Beta']];
        yield 'filter on a JSON path' => [['filter_columns' => 'meta->lang->code', 'filter_keys' => 'id'], ['Beta']];
        yield 'filter on a related JSON path' => [['filter_columns' => 'parent.meta->lang->code', 'filter_keys' => 'en'], ['Beta']];
        yield 'date range' => [
            ['filter_date_column' => 'created_at', 'filter_date_start' => '2026-01-15', 'filter_date_end' => '2026-02-15'],
            ['Beta'],
        ];
        yield 'date range on the qualified column' => [
            ['filter_date_column' => 'posts.created_at', 'filter_date_start' => '2026-02-01'],
            ['Gamma', 'Beta'],
        ];
        yield 'date column without a date is ignored' => [['filter_date_column' => 'secret'], $all];
        yield 'sort ascending' => [['sort_column' => 'title', 'sort_type' => 'asc'], ['Alpha', 'Beta', 'Gamma']];
        yield 'sort descending' => [['sort_column' => 'title', 'sort_type' => 'desc'], $all];
        yield 'sort on the qualified column' => [['sort_column' => 'posts.title', 'sort_type' => 'asc'], ['Alpha', 'Beta', 'Gamma']];
    }

    /**
     * @param  array<string, string>  $request
     * @param  list<string>  $titles
     */
    #[Test]
    #[DataProvider('validRequests')]
    public function it_returns_the_expected_rows(array $request, array $titles): void
    {
        self::assertSame($titles, Post::query()->datatable($request)->pluck('title')->all());
        self::assertSame(
            $titles,
            Post::query()->datatable(DatatableFilter::fromArray($request)->toArray())->pluck('title')->all(),
        );
        $this->assertDataIntact();
    }

    #[Test]
    public function it_filters_on_a_relation_registered_through_resolve_relation_using(): void
    {
        Post::resolveRelationUsing('reviewer', fn (Post $post) => $post->belongsTo(Author::class, 'co_author_id'));

        self::assertSame(
            ['Alpha'],
            Post::query()->datatable(['filter_columns' => 'reviewer.name', 'filter_keys' => 'Bob'])->pluck('title')->all(),
        );
    }

    #[Test]
    public function it_keeps_constraints_already_on_the_query(): void
    {
        self::assertSame(
            ['Beta'],
            Post::query()
                ->where('status', 'live')
                ->datatable(['search_columns' => 'title,status', 'search_key' => 'a'])
                ->pluck('title')
                ->all(),
        );
    }

    #[Test]
    public function it_does_not_validate_or_apply_the_sort_when_sorting_is_off(): void
    {
        self::assertSame('select * from "posts"', Post::query()->datatable(['sort_column' => 'secret'], false)->toSql());
    }

    #[Test]
    public function a_model_hiding_the_default_sort_column_can_still_be_listed(): void
    {
        self::assertSame(2, Author::query()->datatable(DatatableFilter::fromArray([])->toArray())->get()->count());
        self::assertSame(2, Company::query()->datatable()->get()->count());
    }
}
