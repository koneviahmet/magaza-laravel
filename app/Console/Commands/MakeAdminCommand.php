<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Administration\Actions\CreateAdminUserAction;
use App\Domain\Administration\Data\AdminUserData;
use App\Models\User;
use App\Support\Auth\Roles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Description('Yönetim paneli kullanıcısı oluşturur (ilk kurulumda Süper Admin).')]
#[Signature('store:make-admin
        {--name= : Ad soyad}
        {--email= : E-posta}
        {--role=super-admin : Rol (super-admin, admin, editor, support)}')]
class MakeAdminCommand extends Command
{
    public function handle(CreateAdminUserAction $create): int
    {
        $name = $this->option('name') ?: text('Ad soyad', required: true);
        $email = $this->option('email') ?: text('E-posta', required: true);
        $role = Roles::tryFrom((string) $this->option('role'));

        if ($role === null) {
            $this->error('Geçersiz rol.');

            return self::FAILURE;
        }

        // Şifre komut seçeneği olarak alınmaz (shell geçmişinde kalmasın).
        $secret = password('Şifre', required: true, hint: 'Panelde ilk girişte 2FA kurulumu istenecek.');

        $validator = Validator::make(
            ['email' => $email, 'password' => $secret],
            ['email' => ['required', 'email', 'unique:'.User::class.',email'], 'password' => ['required', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = $create->handle(new AdminUserData(
            name: (string) $name,
            email: mb_strtolower((string) $email),
            role: $role,
            password: $secret,
        ));

        $this->info("{$role->label()} oluşturuldu: {$user->email}");
        $this->line('Panel: '.url((string) config('store.admin_path')));

        return self::SUCCESS;
    }
}
