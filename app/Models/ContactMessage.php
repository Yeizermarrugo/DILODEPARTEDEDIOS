<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'whatsapp', 'subject', 'body', 'read_at', 'archived_at'];

    protected $casts = ['read_at' => 'datetime', 'archived_at' => 'datetime'];
}
