<?php

namespace BrendonPietro\AdminPanel\Tests\Audit;

use BrendonPietro\AdminPanel\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An app model with the Auditable trait, for the audit log tests.
 */
class Invoice extends Model
{
    use Auditable;
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['access_token'];

    /** @var list<string> */
    protected array $auditExclude = ['internal_notes'];

    protected function casts(): array
    {
        return ['paid' => 'boolean', 'due_on' => 'date'];
    }
}
