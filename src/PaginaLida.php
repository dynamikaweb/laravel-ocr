<?php

namespace DynamikaSolucoesWeb\Ocr;

final readonly class PaginaLida
{
    public function __construct(public int $numero, public string $texto = '', public ?OrigemDoTexto $origem = null, public ?int $confianca = null, public ?MotivoSemTexto $motivo = null)
    {
    }
}
