<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'role',
        'password',
        'is_verified',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_verified'       => 'boolean',
            'is_active'         => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return ($this->role ?? 'farmer') === 'admin';
    }

    public function isVerified(): bool
    {
        return (bool) $this->is_verified;
    }

    public function isActive(): bool
    {
        return $this->is_active !== false;
    }
}
