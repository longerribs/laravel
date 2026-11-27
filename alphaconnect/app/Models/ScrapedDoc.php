<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ScrapedDoc extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'title',
        'category',
        'url',
        'description',
        'content_markdown',
        'scraped_at',
    ];

    protected $casts = [
        'scraped_at' => 'datetime',
    ];
}
