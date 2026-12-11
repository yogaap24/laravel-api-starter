<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Kindharika\ApiStarter\Tests\Fixtures\Author;
use Kindharika\ApiStarter\Tests\Fixtures\Company;
use Kindharika\ApiStarter\Tests\Fixtures\Post;
use Kindharika\ApiStarter\Tests\TestCase;

abstract class DatatableTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Post::$invoked = [];

        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('tax_number')->nullable();
            $table->timestamps();
        });
        Schema::create('authors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id');
            $table->string('name');
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id');
            $table->foreignId('co_author_id')->nullable();
            $table->foreignId('parent_id')->nullable();
            $table->nullableMorphs('subject');
            $table->string('title');
            $table->string('status')->nullable();
            $table->string('secret')->nullable();
            $table->json('meta')->nullable();
            $table->json('private_meta')->nullable();
            $table->timestamps();
        });

        $acme = Company::query()->create(['name' => 'Acme', 'tax_number' => 'T-1']);
        $globex = Company::query()->create(['name' => 'Globex', 'tax_number' => 'T-2']);
        $ann = Author::query()->create(['company_id' => $acme->id, 'name' => 'Ann', 'password' => 'hash-ann']);
        $bob = Author::query()->create(['company_id' => $globex->id, 'name' => 'Bob', 'password' => 'hash-bob']);

        $alpha = Post::query()->create([
            'author_id' => $ann->id, 'co_author_id' => $bob->id, 'title' => 'Alpha', 'status' => 'draft',
            'secret' => 's1', 'meta' => ['lang' => ['code' => 'en']], 'private_meta' => ['pin' => '1'],
            'created_at' => '2026-01-01 00:00:00',
        ]);
        Post::query()->create([
            'author_id' => $bob->id, 'co_author_id' => $ann->id, 'parent_id' => $alpha->id, 'title' => 'Beta', 'status' => 'live',
            'secret' => 's2', 'meta' => ['lang' => ['code' => 'id']], 'private_meta' => ['pin' => '2'],
            'created_at' => '2026-02-01 00:00:00',
        ]);
        Post::query()->create([
            'author_id' => $bob->id, 'title' => 'Gamma', 'status' => null,
            'secret' => 's3', 'created_at' => '2026-03-01 00:00:00',
        ]);
    }

    protected function assertDataIntact(): void
    {
        self::assertSame([], Post::$invoked, 'A model method was invoked from a column name.');
        self::assertSame(
            ['Alpha' => 'draft', 'Beta' => 'live', 'Gamma' => null],
            Post::query()->orderBy('id')->pluck('status', 'title')->all(),
        );
        self::assertSame(['Ann', 'Bob'], Author::query()->orderBy('id')->pluck('name')->all());
        self::assertSame(['Acme', 'Globex'], Company::query()->orderBy('id')->pluck('name')->all());
    }
}
