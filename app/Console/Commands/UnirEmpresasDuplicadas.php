<?php

namespace App\Console\Commands;

use App\Support\EmpresasDuplicadasPorDocumento;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Une na carteira empresas que já compartilham o mesmo CNPJ/CPF.
 * Não depende do banco da automação — útil quando a sync ficou presa.
 */
class UnirEmpresasDuplicadas extends Command
{
    protected $signature = 'hc:unir-empresas-duplicadas';

    protected $description = 'Une empresas duplicadas na carteira pelo mesmo CNPJ/CPF';

    public function handle(EmpresasDuplicadasPorDocumento $duplicadas): int
    {
        $unidas = DB::transaction(fn () => $duplicadas->unir());

        if ($unidas === 0) {
            $this->components->info('Nenhuma duplicata de CNPJ/CPF encontrada.');

            return self::SUCCESS;
        }

        $this->components->info("{$unidas} duplicata(s) unida(s) pelo CNPJ/CPF.");

        return self::SUCCESS;
    }
}
