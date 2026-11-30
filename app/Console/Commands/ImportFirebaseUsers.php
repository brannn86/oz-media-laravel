<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * One-off migration of listeners from the old site's Firebase Auth (Google
 * sign-in only). Reads the JSON written by the export script: a list of
 * {uid, email, emailVerified, name, photoUrl, disabled, googleId, createdAt}.
 * Safe to run again: anyone already here (by Google id or email) is skipped.
 */
class ImportFirebaseUsers extends Command
{
    protected $signature = 'oz:import-firebase-users {file=storage/app/private/firebase-users.json}';

    protected $description = 'Import listeners exported from the old site\'s Firebase Auth';

    public function handle(): int
    {
        $file = base_path((string) $this->argument('file'));
        $users = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($users)) {
            $this->components->error("Can't read a user list from {$file}.");

            return self::FAILURE;
        }

        $created = $skipped = 0;

        foreach ($users as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || ($row['disabled'] ?? false) || blank($row['googleId'] ?? null)) {
                $skipped++;

                continue;
            }

            if (User::query()->where('google_id', $row['googleId'])->orWhere('email', $email)->exists()) {
                $skipped++;

                continue;
            }

            // Firebase times are GMT; stored as-is they would read 7 hours early in WIB.
            $createdAt = Carbon::parse($row['createdAt'] ?? 'now')->setTimezone(config('app.timezone'));

            (new User)->forceFill([
                'name' => str((string) ($row['name'] ?: str($email)->before('@')))->limit(255, ''),
                'email' => $email,
                'google_id' => $row['googleId'],
                'avatar_url' => $row['photoUrl'] ?? null,
                // Google verified the address when they signed in on the old site.
                'email_verified_at' => $createdAt,
                'created_at' => $createdAt,
            ])->save();

            $created++;
        }

        $this->components->info("Imported {$created} listeners, skipped {$skipped}.");

        return self::SUCCESS;
    }
}
