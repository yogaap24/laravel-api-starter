<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Kindharika\ApiStarter\Exceptions\InvalidDatatableColumnException;
use Kindharika\ApiStarter\Support\DatatableFilter;
use Kindharika\ApiStarter\Tests\Fixtures\Author;
use Kindharika\ApiStarter\Tests\Fixtures\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class DatatableAttackTest extends DatatableTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenNames(): iterable
    {
        yield 'truncate' => ['truncate.x'];
        yield 'truncate, other case' => ['Truncate.x'];
        yield 'delete' => ['delete.x'];
        yield 'forceDelete' => ['forceDelete.x'];
        yield 'forceDelete, snake case' => ['force_delete.x'];
        yield 'custom method with a side effect' => ['archiveEverything.x'];
        yield 'untyped relation' => ['untypedAuthor.name'];
        yield 'static method' => ['staticAuthor.name'];
        yield 'protected method' => ['internalAuthor.name'];
        yield 'truncate as nested segment' => ['author.truncate.x'];
        yield 'delete as nested segment' => ['author.company.delete.x'];
        yield 'unknown relation' => ['nothing.name'];
        yield 'empty relation' => ['.name'];
        yield 'empty nested segment' => ['author..name'];
        yield 'quote in JSON path' => ["meta->a'INJ"];
        yield 'quote in column' => ['title"INJ'];
        yield 'quote in related column' => ["author.name'INJ"];
        yield 'quote in relation' => ["author'INJ.name"];
        yield 'newline inside related column' => ["author.na\nme"];
        yield 'dangling JSON arrow' => ['meta->'];
        yield 'hidden column' => ['secret'];
        yield 'hidden column, other case' => ['SeCrEt'];
        yield 'hidden JSON base' => ['private_meta->pin'];
        yield 'hidden related column' => ['author.password'];
        yield 'hidden related column, other case' => ['author.PASSWORD'];
        yield 'hidden nested related column' => ['author.company.tax_number'];
    }

    #[Test]
    #[DataProvider('forbiddenNames')]
    public function filter_rejects_the_name_and_leaves_data_intact(string $name): void
    {
        $this->assertRejected(['filter_columns' => $name, 'filter_keys' => '1']);
    }

    #[Test]
    #[DataProvider('forbiddenNames')]
    public function search_rejects_the_name_and_leaves_data_intact(string $name): void
    {
        $this->assertRejected(['search_columns' => $name, 'search_key' => '1']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenOwnColumns(): iterable
    {
        yield 'quote in JSON path' => ["meta->a'INJ"];
        yield 'quote in column' => ['title"INJ'];
        yield 'trailing newline' => ["title\n"];
        yield 'trailing newline in JSON path' => ["meta->lang\n"];
        yield 'trailing newline, qualified' => ["posts.title\n"];
        yield 'hidden column' => ['secret'];
        yield 'hidden column, other case' => ['SECRET'];
        yield 'hidden column, qualified' => ['posts.secret'];
        yield 'hidden JSON base' => ['private_meta->pin'];
        yield 'another table' => ['authors.password'];
        yield 'relation' => ['author.name'];
    }

    #[Test]
    #[DataProvider('forbiddenOwnColumns')]
    public function sort_rejects_the_name(string $name): void
    {
        $this->assertRejected(['sort_column' => $name]);
    }

    #[Test]
    #[DataProvider('forbiddenOwnColumns')]
    public function date_filter_rejects_the_name(string $name): void
    {
        $this->assertRejected(['filter_date_column' => $name, 'filter_date_start' => '2026-01-01']);
    }

    #[Test]
    public function a_polymorphic_relation_is_rejected(): void
    {
        $this->expectException(InvalidDatatableColumnException::class);

        Post::query()->datatable(['filter_columns' => 'subject.name', 'filter_keys' => 'x']);
    }

    #[Test]
    public function a_related_column_never_resolves_to_a_hidden_column_of_the_outer_table(): void
    {
        $this->expectException(QueryException::class);

        Author::query()->datatable(['filter_columns' => 'posts.password', 'filter_keys' => 'hash-ann'])->get();
    }

    #[Test]
    public function a_rejected_name_leaves_the_query_without_any_clause(): void
    {
        $query = Post::query();

        try {
            $query->datatable([
                'search_columns' => 'title',
                'search_key' => 'a',
                'filter_columns' => 'status',
                'filter_keys' => 'live',
                'sort_column' => 'secret',
            ]);
            self::fail('The hidden sort column was accepted.');
        } catch (InvalidDatatableColumnException) {
            self::assertSame('select * from "posts"', $query->toSql());
        }
    }

    #[Test]
    public function hidden_and_unknown_names_get_the_same_message(): void
    {
        self::assertSame(
            str_replace('secret', 'nothing.x', InvalidDatatableColumnException::forColumn('secret')->getMessage()),
            InvalidDatatableColumnException::forColumn('nothing.x')->getMessage(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function attackQueries(): iterable
    {
        yield 'truncate via filter' => [['filter_columns' => 'truncate.x', 'filter_keys' => '1']];
        yield 'truncate via search' => [['search_columns' => 'truncate.x', 'search_key' => '1']];
        yield 'injection via sort' => [['sort_column' => "meta->a'INJ"]];
        yield 'password oracle' => [['search_columns' => 'author.password', 'search_key' => 'hash']];
        yield 'invalid UTF-8' => [['sort_column' => "\xFF"]];
    }

    /**
     * @param  array<string, string>  $parameters
     */
    #[Test]
    #[DataProvider('attackQueries')]
    public function an_http_attack_gets_422_and_leaves_data_intact(array $parameters): void
    {
        Route::get('/posts', fn (Request $request) => Post::query()
            ->datatable(DatatableFilter::fromRequest($request)->toArray())
            ->paginate());

        $this->getJson('/posts')->assertOk()->assertJsonCount(3, 'data');
        $response = $this->getJson('/posts?' . http_build_query($parameters));

        $this->assertDataIntact();
        $response->assertUnprocessable();
    }

    /**
     * @param  array<string, string>  $request
     */
    private function assertRejected(array $request): void
    {
        $thrown = null;

        try {
            Post::query()->datatable($request)->get();
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertDataIntact();
        self::assertInstanceOf(InvalidDatatableColumnException::class, $thrown);
        self::assertSame(422, $thrown->getStatusCode());
    }
}
