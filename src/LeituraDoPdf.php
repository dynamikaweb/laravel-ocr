<?php

namespace DynamikaSolucoesWeb\Ocr;

final readonly class LeituraDoPdf
{
    /** @param list<PaginaLida> $paginas */
    public function __construct(public SituacaoDoPdf $situacao, public array $paginas = [])
    {
    }

    public function texto(): string
    {
        return implode("\n\n", array_filter(array_map(fn (PaginaLida $p) => $p->texto, $this->paginas), fn (string $t) => $t !== ''));
    }

    /** @return list<PaginaLida> */
    public function lidasPorMaquina(): array
    {
        return array_values(array_filter($this->paginas, fn (PaginaLida $p) => $p->origem === OrigemDoTexto::OCR));
    }

    /** @return list<PaginaLida> */
    public function semTexto(): array
    {
        return array_values(array_filter($this->paginas, fn (PaginaLida $p) => $p->motivo !== null));
    }

    public function valeTentarDeNovo(): bool
    {
        return $this->situacao === SituacaoDoPdf::SEM_LEITOR || array_filter($this->paginas, fn (PaginaLida $p) => (bool) $p->motivo?->valeTentarDeNovo()) !== [];
    }
}
