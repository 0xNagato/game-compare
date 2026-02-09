<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceAlert extends Model
{
    protected $fillable = [
        'user_id',
        'video_game_id',
        'target_price',
        'currency',
        'region_code',
        'email',
    ];
}
