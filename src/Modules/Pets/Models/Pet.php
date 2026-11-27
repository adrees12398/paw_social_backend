<?php

namespace Modules\Pets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Users\Models\User;

class Pet extends Model
{
    use HasUuids, SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'owner_user_id',
        'name',
        'handle',
        'species_slug',
        'breed_text',
        'birth_date',
        'gender_optional',
        'bio',
        'avatar_key',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(PetMilestone::class, 'pet_id');
    }
}
