<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsHistory extends Model
{
    protected $table = 'cms_histories';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'user_name',
        'action',
        'table_name',
        'record_id',
        'summary',
        'details',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
