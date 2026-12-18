<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Notifications\UserNotificationData;
use App\Support\Urls\PortableUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Storage, URL};
use Tests\TestCase;

class ExportDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_download_is_limited_to_the_user_in_the_signed_link(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('exports/relatorio.xlsx', 'conteúdo de teste');
        $owner       = User::factory()->create();
        $anotherUser = User::factory()->create();
        $url         = URL::temporarySignedRoute('exports.download', now()->addMinute(), [
            'user' => $owner->id,
            'file' => 'relatorio.xlsx',
        ]);

        $this->actingAs($owner)->get($url)
            ->assertOk()
            ->assertDownload('relatorio.xlsx');

        $this->actingAs($anotherUser)->get($url)->assertForbidden();
    }

    /**
     * Link gerado na fila sai com o nome do `APP_URL` (ex.: http://edpbr1204). Quem acessa por outro nome (domínio completo, IP) não
     * resolvia esse nome (DNS_PROBE_FINISHED_NXDOMAIN): a notificação passa a apontar para o endereço atual e a assinatura continua valendo.
     */
    public function test_queued_export_link_works_from_another_server_name(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('exports/producao.xlsx', 'conteúdo de teste');
        $owner = User::factory()->create();

        config(['app.url' => 'http://edpbr1204']);
        URL::forceRootUrl('http://edpbr1204');
        $queued = URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $owner->id, 'file' => 'producao.xlsx']);
        URL::forceRootUrl(null);

        $this->assertStringStartsWith('http://edpbr1204/exports/', $queued);

        // O usuário está no sistema por outro nome: o link da notificação troca o servidor e mantém caminho e assinatura.
        $this->app['request']->server->set('HTTP_HOST', 'edpbr1204.edp.local');
        $this->app['request']->headers->set('host', 'edpbr1204.edp.local');
        $here = UserNotificationData::fromArray(['title' => 'Exportação concluída!', 'message' => 'ok', 'link' => $queued])->actionUrl();

        $this->assertSame(str_replace('http://edpbr1204/', 'http://edpbr1204.edp.local/', $queued), $here);

        $this->actingAs($owner)->get($here)->assertOk()->assertDownload('producao.xlsx');

        // Assinatura adulterada ou vencida continua recusada, por qualquer nome.
        $this->actingAs($owner)->get($here . 'x')->assertForbidden();
        $this->travel(8)->days();
        $this->actingAs($owner)->get($here)->assertForbidden();
    }

    public function test_portable_url_only_rewrites_the_system_own_address(): void
    {
        config(['app.url' => 'http://edpbr1204/es']);
        $this->app['request']->server->set('HTTP_HOST', 'sicode.edp.local');
        $this->app['request']->headers->set('host', 'sicode.edp.local');
        $root = rtrim(request()->root(), '/');

        $this->assertSame($root . '/exports/u/a.xlsx?x=1', PortableUrl::here('http://edpbr1204/es/exports/u/a.xlsx?x=1'));
        $this->assertSame('http://edpbr1204/esx/a', PortableUrl::here('http://edpbr1204/esx/a'));
        $this->assertSame('https://outro.site/es/a', PortableUrl::here('https://outro.site/es/a'));
        $this->assertSame('/storage/exports/a.xlsx', PortableUrl::here('/storage/exports/a.xlsx'));
        $this->assertNull(PortableUrl::here(null));
    }
}
