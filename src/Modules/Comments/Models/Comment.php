<?php

namespace Modules\Comments\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Users\Models\User;

class Comment extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'post_id',
        'author_user_id',
        'parent_comment_id',
        'body',
        'status',
        'reaction_emoji',
        'likes_count',
        'is_edited',
        'is_pinned',
    ];

    protected function casts(): array
    {
        return [
            'likes_count' => 'integer',
            'is_edited' => 'boolean',
            'is_pinned' => 'boolean',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
