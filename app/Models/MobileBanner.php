<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Home-screen banners of the mobile app, managed in the admin panel. */
class MobileBanner extends Model
{
    protected $fillable = ['title', 'subtitle', 'button_text', 'target_type', 'target', 'image', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
