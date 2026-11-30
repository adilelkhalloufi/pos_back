<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class AdministrativeLeave extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'created_by',
        'leave_type',
        'date_from',
        'date_to',
        'status',
        'reason',
        'note',
    ];

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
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
