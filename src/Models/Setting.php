<?php

namespace BrendonPietro\AdminPanel\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A stored setting value (JSON). Read and write settings through
 * settings() / BrendonPietro\AdminPanel\Settings\SettingsRepository.
 *
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
