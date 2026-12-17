<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Access template saved from a user's Page Permissions screen.
 */
class PermissionTemplate extends Model
{
    protected $fillable = [
        'name',
        'description',
        'permissions',
    ];

    protected $casts = [
        'permissions' => 'array',
    ];
}
