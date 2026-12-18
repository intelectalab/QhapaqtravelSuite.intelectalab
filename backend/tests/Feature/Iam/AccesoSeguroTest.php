<?php

use App\Domain\Iam\Support\PasswordCheck;
use App\Domain\Iam\Support\PasswordRules;
use App\Domain\Integrations\Contracts\LeakedPasswords;
use App\Domain\Integrations\Fake\FakeLeakedPasswords;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Hashing\HashManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => $this->withoutMiddleware(ThrottleRequests::class));

function accesoResetToken(string $email): string
{
    $token = Str::random(64);
    DB::connection('pgsql_platform')->table('password_reset_tokens')->updateOrInsert(['email' => $email], ['token' => hash('sha256', $token), 'created_at' => now()]);

    return $token;
}

function accesoErrors(TestResponse $response): string
{
    return (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE);
}

function accesoCountingHasher(): object
{
    $counter = new class(app('hash')) implements Hasher
    {
        public int $checks = 0;

        public function __construct(private readonly HashManager $real) {}

        public function info($hashedValue)
        {
            return $this->real->info($hashedValue);
        }

        public function make($value, array $options = [])
        {
            return $this->real->make($value, $options);
        }

        public function check($value, $hashedValue, array $options = [])
        {
            $this->checks++;

            return $this->real->check($value, $hashedValue, $options);
        }

        public function needsRehash($hashedValue, array $options = [])
        {
            return $this->real->needsRehash($hashedValue, $options);
        }

        public function __call(string $method, array $arguments): mixed
        {
            return $this->real->{$method}(...$arguments);
        }
    };
    app()->instance('hash', $counter);
    Hash::clearResolvedInstance('hash');

    return $counter;
}

it('sin hash igual compara la contraseña contra uno de relleno y nunca la da por buena', function () {
    $hasher = accesoCountingHasher();

    expect(PasswordCheck::matches('cualquier-clave', null))->toBeFalse()
        ->and(PasswordCheck::matches('cualquier-clave', ''))->toBeFalse()
        ->and(PasswordCheck::matches('Clave2026', Hash::make('Clave2026')))->toBeTrue()
        ->and($hasher->checks)->toBe(3);
});

it('un correo que no existe en la agencia cuesta lo mismo que uno real con clave errada', function () {
    $hasher = accesoCountingHasher();

    $this->postJson('/api/v1/auth/login', ['email' => 'nadie@andeshorizonte.pe', 'password' => 'Cualquiera2026'])->assertStatus(401);
    expect($hasher->checks)->toBe(1);

    $this->postJson('/api/v1/auth/login', ['email' => 'lparedes@andeshorizonte.pe', 'password' => 'Cualquiera2026'])->assertStatus(401);
    expect($hasher->checks)->toBe(2);

    $this->postJson('/api/v1/auth/login', ['email' => 'nadie@otra-agencia-que-no-existe.pe', 'password' => 'Cualquiera2026'])->assertStatus(401);
    expect($hasher->checks)->toBe(3);
});

it('el login correcto sigue entrando', function () {
    loginAs('lparedes@andeshorizonte.pe')->assertOk();
});

it('restablecer rechaza una contraseña que aparece en filtraciones y acepta una propia', function () {
    $token = accesoResetToken('lparedes@andeshorizonte.pe');
    $leaked = $this->postJson('/api/v1/auth/password/reset', ['email' => 'lparedes@andeshorizonte.pe', 'token' => $token, 'password' => 'Password2026', 'password_confirmation' => 'Password2026'])->assertStatus(422);

    expect(accesoErrors($leaked))->toContain(PasswordRules::LEAKED)
        ->and(app(LeakedPasswords::class))->toBeInstanceOf(FakeLeakedPasswords::class);

    $this->postJson('/api/v1/auth/password/reset', ['email' => 'lparedes@andeshorizonte.pe', 'token' => $token, 'password' => 'NuevaClave2026', 'password_confirmation' => 'NuevaClave2026'])->assertOk();
});

it('restablecer no acepta más de 72 caracteres porque el resto no contaría', function () {
    $token = accesoResetToken('lparedes@andeshorizonte.pe');
    $long = str_repeat('a1', 37);

    $response = $this->postJson('/api/v1/auth/password/reset', ['email' => 'lparedes@andeshorizonte.pe', 'token' => $token, 'password' => $long, 'password_confirmation' => $long])->assertStatus(422);

    expect(accesoErrors($response))->toContain('hasta 72 caracteres');
});

it('la regla de filtraciones solo revisa texto y deja pasar una contraseña propia', function () {
    $fake = app(LeakedPasswords::class);
    $failed = [];
    $rule = PasswordRules::notLeaked();

    $rule('password', 'MiClaveDeViaje2026', function (string $message) use (&$failed): void {
        $failed[] = $message;
    });
    $rule('password', 'Qwerty123456', function (string $message) use (&$failed): void {
        $failed[] = $message;
    });

    expect($failed)->toBe([PasswordRules::LEAKED])
        ->and($fake->checked)->toBe(['MiClaveDeViaje2026', 'Qwerty123456']);
});
