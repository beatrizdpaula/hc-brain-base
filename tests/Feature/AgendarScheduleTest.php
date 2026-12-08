<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class AgendarScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_token_correto_dispara_schedule_run(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);

        $this->get('/interno/agendar/segredo-de-teste')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('tarefa=schedule');
    }

    public function test_tarefa_honorarios_roda_na_requisicao_e_devolve_a_saida(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);
        Cache::flush();

        Artisan::shouldReceive('call')
            ->once()
            ->with('hc:sincronizar-honorarios')
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("Honorários: 1 empresa(s) atualizada(s), 0 sem cobrança no automacao.\n");

        $this->get('/interno/agendar/segredo-de-teste?tarefa=honorarios')
            ->assertOk()
            ->assertSee('status=ok')
            ->assertSee('Honorários: 1 empresa(s) atualizada(s)');

        $this->assertNull(Cache::get('hc.interno.sync_running'));

        Mockery::close();
    }

    public function test_tarefa_comercial_roda_na_requisicao_e_devolve_a_saida(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);
        Cache::flush();

        Artisan::shouldReceive('call')
            ->once()
            ->with('hc:sincronizar-comercial')
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("Comercial: 3 período(s) atualizado(s).\n");

        $this->get('/interno/agendar/segredo-de-teste?tarefa=comercial')
            ->assertOk()
            ->assertSee('status=ok')
            ->assertSee('Comercial: 3 período(s) atualizado(s)');

        Mockery::close();
    }

    public function test_tarefa_unir_empresas_roda_na_hora_e_mostra_o_resultado(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);
        Cache::flush();

        Artisan::shouldReceive('call')
            ->once()
            ->with('hc:unir-empresas-duplicadas')
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("1 duplicata(s) unida(s) pelo CNPJ/CPF.\n");

        $this->get('/interno/agendar/segredo-de-teste?tarefa=unir-empresas')
            ->assertOk()
            ->assertSee('status=ok')
            ->assertSee('1 duplicata(s) unida(s) pelo CNPJ/CPF');

        $this->assertNull(Cache::get('hc.interno.sync_running'));

        Mockery::close();
    }

    public function test_tarefa_liberar_solta_a_trava_presa(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);
        Cache::flush();
        Cache::put('hc.interno.sync_running', true, now()->addMinutes(30));
        Cache::put('hc.interno.sync_status', "status=iniciando\n", now()->addHour());

        $this->get('/interno/agendar/segredo-de-teste?tarefa=liberar')
            ->assertOk()
            ->assertSee('trava liberada');

        $this->assertNull(Cache::get('hc.interno.sync_running'));
    }

    public function test_tarefa_status_mostra_cache(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);
        Cache::put('hc.interno.sync_status', "status=ok\n", now()->addHour());

        $this->get('/interno/agendar/segredo-de-teste?tarefa=status')
            ->assertOk()
            ->assertSee('status=ok');
    }

    public function test_tarefa_ip_mostra_ip_de_saida(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);

        Http::fake([
            'api.ipify.org' => Http::response('203.0.113.10', 200),
        ]);

        $this->get('/interno/agendar/segredo-de-teste?tarefa=ip')
            ->assertOk()
            ->assertSee('ip_saida=203.0.113.10');
    }

    public function test_tarefa_desconhecida_responde_404(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);

        $this->get('/interno/agendar/segredo-de-teste?tarefa=nao-existe')->assertNotFound();
    }

    public function test_token_errado_responde_404(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);

        $this->get('/interno/agendar/token-errado')->assertNotFound();
    }

    public function test_sem_token_configurado_responde_404(): void
    {
        config(['hc.schedule_token' => null]);

        $this->get('/interno/agendar/qualquer')->assertNotFound();
    }
}
