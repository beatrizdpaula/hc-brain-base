<?php

namespace App\Console\Commands;

use App\Support\EmpresasDuplicadasPorDocumento;
use Illuminate\Console\Command;

/**
 * Une na carteira empresas que já compartilham o mesmo CNPJ/CPF.
 * Não depende do banco da automação — útil quando a sync ficou presa.
 * Cada CNPJ é unido numa transação própria: se um trava, os outros seguem.
 */
class UnirEmpresasDuplicadas extends Command
{
    protected $signature = 'hc:unir-empresas-duplicadas';

    protected $description = 'Une empresas duplicadas na carteira pelo mesmo CNPJ/CPF';

    public function handle(EmpresasDuplicadasPorDocumento $duplicadas): int
    {
        $unidas = $duplicadas->unir();
        $falhas = $duplicadas->falhas();

        if ($unidas === 0 && $falhas === []) {
            $this->components->info('Nenhuma duplicata de CNPJ/CPF encontrada.');

            return self::SUCCESS;
        }

        if ($unidas > 0) {
            $this->components->info("{$unidas} duplicata(s) unida(s) pelo CNPJ/CPF.");
        }

        foreach ($falhas as $falha) {
            $this->components->warn($falha);
        }

        return $falhas === [] ? self::SUCCESS : self::FAILURE;
    }
}
