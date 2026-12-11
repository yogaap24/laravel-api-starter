<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

final class Post extends Model
{
    /** @var list<string> Methods that ran although no client may reach them. */
    public static array $invoked = [];

    protected $guarded = [];

    protected $hidden = ['secret', 'private_meta'];

    protected $casts = ['meta' => 'array', 'private_meta' => 'array'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    public function coAuthor(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'co_author_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subject(): MorphTo
    {
        self::$invoked[] = 'subject';

        return $this->morphTo();
    }

    public function untypedAuthor()
    {
        self::$invoked[] = 'untypedAuthor';

        return $this->belongsTo(Author::class, 'author_id');
    }

    public function archiveEverything(): int
    {
        self::$invoked[] = 'archiveEverything';

        return self::query()->update(['status' => 'archived']);
    }

    public static function staticAuthor(): BelongsTo
    {
        self::$invoked[] = 'staticAuthor';

        return (new self)->author();
    }

    protected function internalAuthor(): BelongsTo
    {
        self::$invoked[] = 'internalAuthor';

        return $this->author();
    }
}
