<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Author extends Model
{
    protected $guarded = [];

    protected $hidden = ['password', 'created_at'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
