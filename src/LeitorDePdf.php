<?php

namespace DynamikaSolucoesWeb\Ocr;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Throwable;

class LeitorDePdf
{
    private const int TEMPO_DO_POPPLER = 60;

    private const int PONTOS_POR_POLEGADA = 72;

    private const float GANHO_SOBRE_O_TEXTO = 1.2;

    public function ocrDisponivel(): bool
    {
        $saida = $this->rodar([$this->programa('tesseract'), '--list-langs'], self::TEMPO_DO_POPPLER);

        return $saida?->successful() && in_array((string) config('ocr.idioma'), preg_split('/\s+/', $saida->output() . $saida->errorOutput()), true);
    }

    /** @param ?callable(PaginaLida): void $aoLerPagina */
    public function ler(string $caminho, ?callable $aoLerPagina = null): LeituraDoPdf
    {
        $caminho = realpath($caminho) ?: $caminho;
        $dados = $this->rodar([$this->programa('pdfinfo'), '-f', '1', '-l', '100000', $caminho], self::TEMPO_DO_POPPLER);

        if (! $dados?->successful()) {
            return new LeituraDoPdf($this->porQueNaoAbriu($dados));
        }

        $medidas = $this->medidas($dados->output());

        if (! $medidas) {
            return new LeituraDoPdf(SituacaoDoPdf::COM_DEFEITO);
        }

        $saida = $this->rodar([$this->programa('pdftotext'), '-enc', 'UTF-8', $caminho, '-'], self::TEMPO_DO_POPPLER);

        if (! $saida?->successful()) {
            return new LeituraDoPdf($this->porQueNaoAbriu($saida));
        }

        $textos = array_map(TabelaDoTesseract::limpar(...), explode("\f", $saida->output()));

        $imagens = null;
        $temOcr = null;
        $porImagem = 0;
        $paginas = [];

        foreach ($medidas as $numero => [$largura, $altura]) {
            $texto = $textos[$numero - 1] ?? '';
            $letras = $this->letras($texto);

            $pagina = match (true) {
                $letras >= (int) config('ocr.letras_que_bastam') && ($letras >= (int) config('ocr.letras_com_imagem') || (($imagens ??= $this->areaDasImagens($caminho))[$numero] ?? 0.0) < (float) config('ocr.parte_da_folha') * $largura * $altura) => new PaginaLida($numero, $texto, OrigemDoTexto::PDF),
                ! ($temOcr ??= $this->ocrDisponivel()) => $this->semOcr($numero, $texto, MotivoSemTexto::OCR_INDISPONIVEL),
                ++$porImagem > (int) config('ocr.paginas_por_arquivo') => $this->semOcr($numero, $texto, MotivoSemTexto::PASSOU_DO_LIMITE),
                default => $this->porImagem($caminho, $numero, max($largura, $altura), $texto),
            };

            $paginas[] = $pagina;
            $aoLerPagina && $aoLerPagina($pagina);
        }

        return new LeituraDoPdf(SituacaoDoPdf::LIDO, $paginas);
    }

    private function porImagem(string $caminho, int $numero, float $lado, string $textoDoPdf): PaginaLida
    {
        $tempo = max(1, (int) config('ocr.tempo_por_pagina'));
        $pontos = (int) min((int) config('ocr.pontos'), floor((int) config('ocr.maior_lado') * self::PONTOS_POR_POLEGADA / $lado));

        try {
            $imagem = Process::timeout($tempo)->run([$this->programa('pdftoppm'), '-f', (string) $numero, '-l', (string) $numero, '-r', (string) max(1, $pontos), '-cropbox', '-gray', '-png', $caminho]);

            if (! $imagem->successful() || $imagem->output() === '') {
                return $this->semOcr($numero, $textoDoPdf, MotivoSemTexto::FALHOU);
            }

            $leitura = Process::timeout($tempo)->env(['OMP_THREAD_LIMIT' => (string) config('ocr.processadores')])->input($imagem->output())
                ->run([$this->programa('tesseract'), 'stdin', 'stdout', '-l', (string) config('ocr.idioma'), '--dpi', (string) max(70, $pontos), '--psm', '1', '-c', 'tessedit_create_tsv=1']);
        } catch (ProcessTimedOutException) {
            return $this->semOcr($numero, $textoDoPdf, MotivoSemTexto::DEMOROU);
        } catch (Throwable) {
            return $this->semOcr($numero, $textoDoPdf, MotivoSemTexto::FALHOU);
        }

        if (! $leitura->successful() || ! TabelaDoTesseract::reconhece($leitura->output())) {
            return $this->semOcr($numero, $textoDoPdf, MotivoSemTexto::FALHOU);
        }

        [$texto, $confianca] = TabelaDoTesseract::ler($leitura->output());

        return match (true) {
            $texto === '', $textoDoPdf !== '' && ! $this->trazMais($texto, $textoDoPdf) => $this->semOcr($numero, $textoDoPdf, MotivoSemTexto::EM_BRANCO),
            $confianca < (int) config('ocr.confianca_minima') => $this->semOcr($numero, $textoDoPdf, MotivoSemTexto::ILEGIVEL),
            default => new PaginaLida($numero, $texto, OrigemDoTexto::OCR, $confianca),
        };
    }

    private function semOcr(int $numero, string $textoDoPdf, MotivoSemTexto $motivo): PaginaLida
    {
        return $textoDoPdf === '' ? new PaginaLida($numero, motivo: $motivo) : new PaginaLida($numero, $textoDoPdf, OrigemDoTexto::PDF, motivo: $motivo === MotivoSemTexto::EM_BRANCO ? null : $motivo);
    }

    private function trazMais(string $daImagem, string $doPdf): bool
    {
        $letras = $this->letras($doPdf);

        return $this->letras($daImagem) > $letras * ($letras >= (int) config('ocr.letras_que_bastam') ? self::GANHO_SOBRE_O_TEXTO : 1);
    }

    /** @return array<int, float> */
    private function areaDasImagens(string $caminho): array
    {
        $saida = $this->rodar([$this->programa('pdfimages'), '-list', $caminho], self::TEMPO_DO_POPPLER);
        preg_match_all('/^\h*(\d+)\h+\d+\h+(?:image|stencil)\h+(\d+)\h+(\d+)\h.*\h(\d+)\h+(\d+)\h+\S+\h+\S+\h*$/m', $saida?->successful() ? $saida->output() : '', $imagens, PREG_SET_ORDER);
        $areas = [];

        foreach ($imagens as [, $pagina, $largura, $altura, $pontosX, $pontosY]) {
            $areas[(int) $pagina] = ($areas[(int) $pagina] ?? 0.0) + $largura * $altura * self::PONTOS_POR_POLEGADA ** 2 / (max(1, (int) $pontosX) * max(1, (int) $pontosY));
        }

        return $areas;
    }

    private function letras(string $texto): int
    {
        return (int) preg_match_all('/[\p{L}\d]/u', $texto);
    }

    /** @return array<int, array{float, float}> */
    private function medidas(string $dados): array
    {
        preg_match_all('/^Page\s+(\d+)\s+size:\s+([\d.]+) x ([\d.]+)/m', $dados, $paginas, PREG_SET_ORDER);

        return array_combine(array_map(fn (array $p) => (int) $p[1], $paginas), array_map(fn (array $p) => [max(1.0, (float) $p[2]), max(1.0, (float) $p[3])], $paginas));
    }

    private function porQueNaoAbriu(?ProcessResult $dados): SituacaoDoPdf
    {
        return match (true) {
            $dados === null, $dados->exitCode() === 127 => SituacaoDoPdf::SEM_LEITOR,
            str_contains($dados->errorOutput(), 'Incorrect password') => SituacaoDoPdf::PEDE_SENHA,
            str_contains($dados->errorOutput(), 'Error') => SituacaoDoPdf::COM_DEFEITO,
            default => SituacaoDoPdf::SEM_LEITOR,
        };
    }

    private function programa(string $nome): string
    {
        return (string) (config("ocr.programas.{$nome}") ?: $nome);
    }

    /** @param list<string> $comando */
    private function rodar(array $comando, int $segundos): ?ProcessResult
    {
        try {
            return Process::timeout($segundos)->run($comando);
        } catch (Throwable) {
            return null;
        }
    }
}
