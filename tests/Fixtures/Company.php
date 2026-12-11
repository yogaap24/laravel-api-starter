<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class Company extends Model
{
    protected $guarded = [];

    protected $hidden = ['tax_number'];
}
