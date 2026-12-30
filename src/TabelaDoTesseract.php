<?php

namespace DynamikaSolucoesWeb\Ocr;

/** @internal */
class TabelaDoTesseract
{
    private const int PALAVRA = 5;

    public static function reconhece(string $saida): bool
    {
        return str_starts_with($saida, "level\t");
    }

    /** @return array{string, int} */
    public static function ler(string $tabela): array
    {
        $texto = '';
        $anterior = null;
        $soma = $letras = 0;

        foreach (preg_split('/\R/', $tabela) as $linha) {
            $colunas = explode("\t", $linha, 12);

            if (count($colunas) < 12 || (int) $colunas[0] !== self::PALAVRA || trim($colunas[11]) === '') {
                continue;
            }

            [, , $bloco, $paragrafo, $numero] = $colunas;
            $texto .= match (true) {
                $anterior === null => '',
                $anterior === [$bloco, $paragrafo, $numero] => ' ',
                array_slice($anterior, 0, 2) === [$bloco, $paragrafo] => "\n",
                default => "\n\n",
            } . trim($colunas[11]);
            $anterior = [$bloco, $paragrafo, $numero];

            $tamanho = mb_strlen(trim($colunas[11]));
            $letras += $tamanho;
            $soma += max(0.0, (float) $colunas[10]) * $tamanho;
        }

        $texto = self::limpar($texto);

        return [preg_match('/[\p{L}\d]/u', $texto) ? $texto : '', $letras ? (int) round($soma / $letras) : 0];
    }

    public static function limpar(string $texto): string
    {
        return trim(preg_replace('/(\p{L})[-‐]\h*\R\s*(\p{Ll})/u', '$1$2', mb_scrub(str_replace("\0", '', $texto))));
    }
}
