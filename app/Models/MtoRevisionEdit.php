<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MtoRevisionEdit extends Model
{
    protected $guarded = [];

    protected $casts = [
        'items' => 'array',
        'old_items' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function revision()
    {
        return $this->belongsTo(MtoRevision::class, 'mto_revision_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
