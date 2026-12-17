<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'cover_letter_instructions', 'application_profile'])]
#[Hidden(['password', 'remember_token', 'cover_letter_instructions', 'application_profile'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @return HasOne<SearchSettings, $this> */
    public function searchSettings(): HasOne
    {
        return $this->hasOne(SearchSettings::class);
    }

    public function coverLetterTemplatePath(): string
    {
        return "cover-letter-templates/{$this->id}.docx";
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'cover_letter_instructions' => 'encrypted',
            'application_profile' => 'encrypted',
        ];
    }
}
