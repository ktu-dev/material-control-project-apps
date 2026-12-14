<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialRequestEdit extends Model
{
    protected $guarded = [];

    protected $casts = [
        'items' => 'array',
        'old_items' => 'array',
        'tanggal_request' => 'datetime',
        'old_tanggal_request' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function materialRequest()
    {
        return $this->belongsTo(MaterialRequest::class);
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
