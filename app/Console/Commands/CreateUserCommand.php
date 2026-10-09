<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateUserCommand extends Command
{
    protected $signature = 'user:create';

    protected $description = 'Create an administrator account that can complete onboarding later';

    public function handle(CreateNewUser $creator): int
    {
        $name = (string) $this->ask('Name');
        $email = (string) $this->ask('Email');
        $phone = (string) $this->ask('Phone number');
        $password = (string) $this->secret('Password');

        try {
            $user = $creator->create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password' => $password,
                'password_confirmation' => $password,
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->components->info("User {$user->email} created. Sign in to complete onboarding.");

        return self::SUCCESS;
    }
}
