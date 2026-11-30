<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class AbsenceAuthorization extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'created_by',
        'date',
        'start_time',
        'end_time',
        'status',
        'reason',
        'note',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
