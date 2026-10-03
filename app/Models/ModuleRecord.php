<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleRecord extends Model
{
    protected $table = 'cms_modules';

    protected $primaryKey = 'name';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['name', 'version', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
