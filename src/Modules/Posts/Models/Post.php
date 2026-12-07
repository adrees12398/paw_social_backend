<?php

namespace Modules\Posts\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Comments\Models\Comment;
use Modules\Media\Models\PostMedia;
use Modules\Pets\Models\Pet;
use Modules\Users\Models\User;

class Post extends Model
{
    use HasUuids, SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'author_user_id',
        'caption',
        'visibility',
        'status',
        'context_tag',
        'allow_cheers',
        'shares_count',
    ];

    protected function casts(): array
    {
        return [
            'allow_cheers' => 'boolean',
            'shares_count' => 'integer',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function pets(): BelongsToMany
    {
        return $this->belongsToMany(Pet::class, 'post_pets', 'post_id', 'pet_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PostMedia::class, 'post_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id');
    }
}
