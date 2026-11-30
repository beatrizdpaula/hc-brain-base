<?php

namespace App\Http\Requests;

use App\Models\SolicitacaoRelatorio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalvarSolicitacaoRelatorioRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['required', 'string', 'max:2000'],
            'solicitante' => ['required', 'string', 'max:255'],
            'area' => ['required', 'string', 'max:120'],
            'responsavel' => ['nullable', 'string', 'max:255'],
            'empresaId' => ['nullable', 'string', 'exists:empresas,id'],
            'status' => ['required', Rule::in(SolicitacaoRelatorio::STATUS)],
            'prioridade' => ['required', Rule::in(SolicitacaoRelatorio::PRIORIDADES)],
            'prazo' => ['required', 'date'],
            'entregueEm' => ['nullable', 'date'],
            'linkEntrega' => ['nullable', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'empresaId' => 'empresa',
            'entregueEm' => 'data de entrega',
            'linkEntrega' => 'link da entrega',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'empresaId.exists' => 'A empresa escolhida não está na carteira.',
            'linkEntrega.url' => 'O link da entrega precisa começar com http:// ou https://.',
        ];
    }

    /**
     * Só a entregue tem data de entrega: sem data informada vale o dia de hoje,
     * e voltar para outro status apaga a data para não contar como entregue.
     *
     * @return array<string, mixed>
     */
    public function paraOBanco(): array
    {
        $status = $this->string('status')->toString();
        $entregue = $status === 'Entregue';

        return [
            'titulo' => $this->string('titulo')->toString(),
            'descricao' => $this->string('descricao')->toString(),
            'solicitante' => $this->string('solicitante')->toString(),
            'area' => $this->string('area')->toString(),
            'responsavel' => $this->filled('responsavel') ? $this->string('responsavel')->toString() : null,
            'empresa_id' => $this->input('empresaId') ?: null,
            'status' => $status,
            'prioridade' => $this->string('prioridade')->toString(),
            'prazo' => $this->date('prazo'),
            'entregue_em' => $entregue ? ($this->date('entregueEm') ?? today()) : null,
            'link_entrega' => $this->filled('linkEntrega') ? $this->string('linkEntrega')->toString() : null,
        ];
    }
}
