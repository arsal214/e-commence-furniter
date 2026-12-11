<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shopper's saved search: a listing page plus its filters. */
class SavedSearch extends Model
{
    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'name', 'path', 'params', 'email_alerts', 'last_seen_id'];

    protected $casts = ['params' => 'array', 'email_alerts' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }

    public function url(): string
    {
        return url($this->path) . ($this->params ? '?' . http_build_query($this->params) : '');
    }
}
