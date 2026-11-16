<?php

// Gera sessões autenticadas (cookie já criptografado) para os usuários do roteiro de provas, sem senha:
// grava a sessão no store configurado como o SessionGuard faria. SÓ para a stack de provas (sicode_upgrade).
// Uso (dentro do container): php scripts/upgrade/provas/sessoes.php < roteiro.json  > sessoes.json

use App\Models\{Service, User};
use Illuminate\Auth\SessionGuard;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../vendor/autoload.php';

$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = DB::connection()->getDatabaseName();

if (! in_array($db, ['sicode_upgrade'], true) && ! getenv('PROVAS_FORCE')) {
    fwrite(STDERR, "Recusado: banco '$db' não é a cópia de provas (sicode_upgrade).\n");
    exit(1);
}

$roteiro    = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$cookieName = config('session.cookie');
$out        = ['cookie' => $cookieName, 'banco' => $db, 'personas' => [], 'servicos' => []];

foreach ($roteiro['personas'] as $nome => $userId) {
    $user = User::query()->find($userId);

    if (! $user) {
        fwrite(STDERR, "Persona $nome: usuário $userId não existe\n");

        continue;
    }

    $session = app('session')->driver();
    $session->setId(null);
    $session->start();
    $session->put('login_web_' . sha1(SessionGuard::class), $user->getAuthIdentifier());
    $session->put('password_hash_web', $user->getAuthPassword());
    $session->save();

    $value = encrypt(CookieValuePrefix::create($cookieName, app('encrypter')->getKey()) . $session->getId(), false);

    $out['personas'][$nome] = ['user' => $user->id, 'name' => $user->name, 'cookie' => $value];
}

foreach (Service::query()->get(['uuid', 'folder']) as $s) {
    $out['servicos'][$s->folder] = $s->uuid;
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
