<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Audit log: one row per admin decision (who, what, on which record, from where). */
class AdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admin_id', 'action', 'subject_type', 'subject_id', 'summary', 'ip'];

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public static function log(string $action, ?Model $subject, string $summary): void
    {
        static::create(['admin_id' => auth()->id(), 'action' => $action, 'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(), 'summary' => mb_substr($summary, 0, 300), 'ip' => request()->ip()]);
    }
}
