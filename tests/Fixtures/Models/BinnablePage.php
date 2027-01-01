<?php

declare(strict_types=1);

namespace Capell\Tags\Tests\Fixtures\Models;

use Capell\Tags\Models\Concerns\HasTags;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A tagged record that goes into the bin first, as an article does. */
final class BinnablePage extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasTags;
    use SoftDeletes;

    /** @var string|null */
    protected $table = 'pages';

    /** @var list<string> */
    protected $guarded = [];
}
