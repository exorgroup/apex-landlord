<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Support\Facades\Storage;

/**
 * The profile of a landlord operator (see the operator_profiles migration). One row per host
 * user, created the first time the operator is saved; an operator without one shows their
 * `users.name` split into first name and surname.
 */
class OperatorProfile extends Model
{
    public const FIELDS = ['first_name', 'last_name', 'phone', 'address', 'city', 'country', 'comments'];

    protected $fillable = ['user_id', 'first_name', 'last_name', 'phone', 'address', 'city', 'country', 'comments', 'avatar_path'];

    /** Where photos are kept: a private disk by default, served through the operators' own route. */
    public static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('landlord.operators.avatar_disk', 'local'));
    }

    public static function directory(): string
    {
        return trim((string) config('landlord.operators.avatar_directory', 'landlord/avatars'), '/');
    }

    /** The form's values for a user: the profile, or the name split for an operator without one. */
    public static function valuesFor(\Illuminate\Database\Eloquent\Model $user, ?self $profile): array
    {
        if ($profile) {
            return $profile->only(self::FIELDS);
        }
        [$first, $last] = array_pad(explode(' ', trim((string) $user->name), 2), 2, '');

        return ['first_name' => $first, 'last_name' => $last] + array_fill_keys(array_slice(self::FIELDS, 2), null);
    }
}
