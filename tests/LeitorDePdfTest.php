<?php

namespace DynamikaSolucoesWeb\Ocr\Tests;

use DynamikaSolucoesWeb\Ocr\LeitorDePdf;
use DynamikaSolucoesWeb\Ocr\LeituraDoPdf;
use DynamikaSolucoesWeb\Ocr\MotivoSemTexto;
use DynamikaSolucoesWeb\Ocr\OcrServiceProvider;
use DynamikaSolucoesWeb\Ocr\OrigemDoTexto;
use DynamikaSolucoesWeb\Ocr\PaginaLida;
use DynamikaSolucoesWeb\Ocr\SituacaoDoPdf;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Orchestra\Testbench\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException as TempoEsgotado;
use Symfony\Component\Process\Process as ProcessoDoSymfony;

class LeitorDePdfTest extends TestCase
{
    private const string TEXTO = 'Este parágrafo já era texto no arquivo e tem letras de sobra para dispensar a leitura por imagem.';

    private const string A4 = '595.32 x 841.92';

    /** @var list<PendingProcess> */
    private array $rodados = [];

    protected function getPackageProviders($app): array
    {
        return [OcrServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Process::preventStrayProcesses();
    }

    public function test_pagina_que_ja_tem_texto_nao_passa_pelo_ocr(): void
    {
        $leitura = $this->ler([self::TEXTO]);

        $this->assertSame(SituacaoDoPdf::LIDO, $leitura->situacao);
        $this->assertSame(OrigemDoTexto::PDF, $leitura->paginas[0]->origem);
        $this->assertSame(self::TEXTO, $leitura->texto());
        $this->assertSame([], $this->comandos('tesseract'));
        $this->assertSame([], $this->comandos('pdftoppm'));
    }

    public function test_so_a_pagina_de_imagem_passa_pelo_ocr(): void
    {
        $leitura = $this->ler([self::TEXTO, '', self::TEXTO], ['tesseract' => $this->tabela([['Portaria', 96], ['nº', 90]])]);

        $this->assertSame([1, 2, 3], array_column($leitura->paginas, 'numero'));
        $this->assertSame('Portaria nº', $leitura->paginas[1]->texto);
        $this->assertSame([2], array_column($leitura->lidasPorMaquina(), 'numero'));
        $this->assertSame([], $leitura->semTexto());
        $this->assertCount(1, $this->comandos('pdftoppm'));
        $this->assertSame('2', $this->depoisDe('-f', $this->comandos('pdftoppm')[0]->command));
        $this->assertSame('2', $this->depoisDe('-l', $this->comandos('pdftoppm')[0]->command));
    }

    public function test_a_imagem_vai_direto_ao_tesseract_sem_arquivo_temporario(): void
    {
        $this->ler([''], ['pdftoppm' => 'bytes da imagem']);

        $leitura = $this->comandos('tesseract')[1];
        $this->assertSame("bytes da imagem\n", $leitura->input);
        $this->assertSame(['stdin', 'stdout'], array_slice($leitura->command, 1, 2));
        $this->assertSame('por', $this->depoisDe('-l', $leitura->command));
    }

    public function test_folha_grande_usa_menos_pontos(): void
    {
        $this->ler(['', ''], medidas: [self::A4, '2383.94 x 3370.39']);

        [$a4, $a0] = $this->comandos('pdftoppm');
        $this->assertSame('300', $this->depoisDe('-r', $a4->command));
        $this->assertSame('106', $this->depoisDe('-r', $a0->command));
    }

    public function test_confianca_pesa_pelo_tamanho_da_palavra(): void
    {
        $leitura = $this->ler([''], ['tesseract' => $this->tabela([['a', 10], ['aposentadoria', 95]])]);

        $this->assertSame(89, $leitura->paginas[0]->confianca);
    }

    public function test_leitura_pouco_confiavel_e_descartada(): void
    {
        $leitura = $this->ler([''], ['tesseract' => $this->tabela([['xq7', 20], ['ilw', 31]])]);

        $this->assertSame('', $leitura->texto());
        $this->assertSame(MotivoSemTexto::ILEGIVEL, $leitura->paginas[0]->motivo);
    }

    public function test_pagina_em_branco(): void
    {
        $leitura = $this->ler([''], ['tesseract' => $this->tabela([])]);

        $this->assertSame(MotivoSemTexto::EM_BRANCO, $leitura->paginas[0]->motivo);
        $this->assertFalse($leitura->valeTentarDeNovo());
    }

    public function test_pouco_texto_e_mantido_quando_a_imagem_nao_tem_nada(): void
    {
        $leitura = $this->ler(['Fls. 12'], ['tesseract' => $this->tabela([])]);

        $this->assertSame('Fls. 12', $leitura->texto());
        $this->assertSame([], $leitura->semTexto());
    }

    public function test_texto_exato_do_pdf_nao_e_trocado_pelo_lido_da_imagem(): void
    {
        $pagina = $this->ler(['Fls. 12'], ['tesseract' => $this->tabela([['Fis.', 89], ['12', 90]])])->paginas[0];

        $this->assertSame('Fls. 12', $pagina->texto);
        $this->assertSame(OrigemDoTexto::PDF, $pagina->origem);
        $this->assertNull($pagina->motivo);
    }

    public function test_imagem_com_mais_texto_que_o_pdf_vale_a_leitura(): void
    {
        $pagina = $this->ler(['Fls. 12'], ['tesseract' => $this->tabela([['Portaria', 95], ['Fls.', 95], ['12', 95]])])->paginas[0];

        $this->assertSame('Portaria Fls. 12', $pagina->texto);
        $this->assertSame(OrigemDoTexto::OCR, $pagina->origem);
    }

    public function test_digitalizada_com_cabecalho_em_texto_passa_pelo_ocr(): void
    {
        $pagina = $this->ler([self::TEXTO], ['pdfimages' => $this->imagens([[1, 'image', 120, 103, 134], [1, 'image', 1240, 1754, 184]]), 'tesseract' => $this->tabela([[self::TEXTO, 95], ['Nomeia a servidora aprovada em concurso', 95]])])->paginas[0];

        $this->assertSame(OrigemDoTexto::OCR, $pagina->origem);
        $this->assertStringContainsString('Nomeia a servidora', $pagina->texto);
        $this->assertCount(1, $this->comandos('pdfimages'));
    }

    public function test_imagem_grande_so_conta_na_pagina_dela_e_em_tiras_soma(): void
    {
        $leitura = $this->ler([self::TEXTO, self::TEXTO], ['pdfimages' => $this->imagens([[2, 'stencil', 1240, 600, 184], [2, 'stencil', 1240, 600, 184]]), 'tesseract' => $this->tabela([[str_repeat(self::TEXTO, 2), 95]])]);

        $this->assertSame([2], array_column($leitura->lidasPorMaquina(), 'numero'));
    }

    public function test_brasao_mascara_e_pagina_cheia_de_texto_nao_pedem_ocr(): void
    {
        $this->ler([self::TEXTO, self::TEXTO, str_repeat(self::TEXTO, 20)], ['pdfimages' => $this->imagens([[1, 'image', 120, 103, 134], [2, 'smask', 1240, 1754, 150], [3, 'image', 1240, 1754, 150]])]);

        $this->assertSame([], $this->comandos('tesseract'));
    }

    public function test_foto_grande_sem_texto_a_mais_mantem_o_texto_do_pdf(): void
    {
        $pagina = $this->ler([self::TEXTO], ['pdfimages' => $this->imagens([[1, 'image', 1240, 1754, 150]]), 'tesseract' => $this->tabela([[self::TEXTO . ' Ilha', 95]])])->paginas[0];

        $this->assertSame([self::TEXTO, OrigemDoTexto::PDF, null], [$pagina->texto, $pagina->origem, $pagina->motivo]);
    }

    public function test_sem_o_pdfimages_vale_o_texto(): void
    {
        $this->assertSame(self::TEXTO, $this->ler([self::TEXTO], ['pdfimages' => Process::result(exitCode: 127)])->texto());
        $this->assertSame([], $this->comandos('tesseract'));
    }

    public function test_sem_tesseract_le_o_que_da_e_diz_o_que_faltou(): void
    {
        $leitura = $this->ler([self::TEXTO, ''], ['--list-langs' => Process::result(exitCode: 127)]);

        $this->assertSame(self::TEXTO, $leitura->texto());
        $this->assertSame(MotivoSemTexto::OCR_INDISPONIVEL, $leitura->paginas[1]->motivo);
        $this->assertTrue($leitura->valeTentarDeNovo());
        $this->assertSame([], $this->comandos('pdftoppm'));
    }

    public function test_tesseract_sem_portugues_nao_serve(): void
    {
        $this->fingir([''], ['--list-langs' => "List of available languages (2):\neng\nosd\n"]);

        $this->assertFalse((new LeitorDePdf())->ocrDisponivel());
    }

    public function test_confere_o_tesseract_uma_vez_por_arquivo(): void
    {
        $this->ler(['', '', '']);

        $this->assertCount(4, $this->comandos('tesseract'));
    }

    public function test_para_no_limite_de_paginas_por_imagem(): void
    {
        config(['ocr.paginas_por_arquivo' => 1]);
        $leitura = $this->ler(['', '', self::TEXTO]);

        $this->assertNull($leitura->paginas[0]->motivo);
        $this->assertSame(MotivoSemTexto::PASSOU_DO_LIMITE, $leitura->paginas[1]->motivo);
        $this->assertSame(OrigemDoTexto::PDF, $leitura->paginas[2]->origem);
    }

    public function test_pagina_demorada_nao_impede_as_outras(): void
    {
        $leitura = $this->ler(['', self::TEXTO], ['tesseract' => fn () => $this->demorar()]);

        $this->assertSame(MotivoSemTexto::DEMOROU, $leitura->paginas[0]->motivo);
        $this->assertSame(self::TEXTO, $leitura->texto());
    }

    public function test_pagina_com_defeito_nao_impede_as_outras(): void
    {
        $leitura = $this->ler(['', self::TEXTO], ['pdftoppm' => Process::result(exitCode: 1)]);

        $this->assertSame(MotivoSemTexto::FALHOU, $leitura->paginas[0]->motivo);
        $this->assertSame(self::TEXTO, $leitura->texto());
    }

    public function test_resposta_fora_do_formato_nao_passa_por_pagina_em_branco(): void
    {
        $this->assertSame(MotivoSemTexto::FALHOU, $this->ler([''], ['tesseract' => 'Portaria nº 1'])->paginas[0]->motivo);
        $this->assertSame('tessedit_create_tsv=1', $this->depoisDe('-c', $this->comandos('tesseract')[1]->command));
    }

    public function test_diz_por_que_o_arquivo_nao_abriu(): void
    {
        $casos = [
            [Process::result(errorOutput: 'Command Line Error: Incorrect password', exitCode: 1), SituacaoDoPdf::PEDE_SENHA],
            [Process::result(errorOutput: "Syntax Error: Couldn't read xref table", exitCode: 1), SituacaoDoPdf::COM_DEFEITO],
            [Process::result(errorOutput: 'sh: pdfinfo: not found', exitCode: 127), SituacaoDoPdf::SEM_LEITOR],
        ];

        foreach ($casos as [$resposta, $situacao]) {
            $this->assertSame($situacao, $this->ler([self::TEXTO], ['pdfinfo' => $resposta])->situacao);
            $this->assertSame($situacao, $this->ler([self::TEXTO], ['pdftotext' => $resposta])->situacao);
        }
    }

    public function test_monta_linhas_e_paragrafos_e_junta_a_palavra_cortada(): void
    {
        $tabela = $this->tabela([['Concede', 95, 1, 1, 1], ['aposen-', 95, 1, 1, 1], ['tadoria', 95, 1, 1, 2], ['ao', 95, 1, 1, 2], ['servidor.', 95, 1, 1, 3], ['Art.', 95, 1, 2, 1], ['1º', 95, 1, 2, 1]]);

        $this->assertSame("Concede aposentadoria ao\nservidor.\n\nArt. 1º", $this->ler([''], ['tesseract' => $tabela])->texto());
    }

    public function test_avisa_a_cada_pagina_lida(): void
    {
        $this->fingir([self::TEXTO, '']);
        $numeros = [];
        (new LeitorDePdf())->ler('processo.pdf', function (PaginaLida $pagina) use (&$numeros) {
            $numeros[] = $pagina->numero;
        });

        $this->assertSame([1, 2], $numeros);
    }

    /**
     * @param list<string> $textos
     * @param array<string, mixed> $respostas
     * @param ?list<string> $medidas
     */
    private function ler(array $textos, array $respostas = [], ?array $medidas = null): LeituraDoPdf
    {
        $this->fingir($textos, $respostas, $medidas);

        return (new LeitorDePdf())->ler('processo.pdf');
    }

    /**
     * @param list<string> $textos
     * @param array<string, mixed> $respostas
     * @param ?list<string> $medidas
     */
    private function fingir(array $textos, array $respostas = [], ?array $medidas = null): void
    {
        $this->rodados = [];
        $medidas ??= array_fill(0, count($textos), self::A4);
        $respostas += [
            'pdfinfo' => implode("\n", array_map(fn (int $i) => sprintf('Page %4d size:  %s pts', $i + 1, $medidas[$i]), array_keys($medidas))),
            'pdftotext' => implode("\f", $textos) . "\f",
            'pdftoppm' => 'imagem',
            'pdfimages' => $this->imagens([]),
            '--list-langs' => "List of available languages (3):\neng\nosd\npor\n",
            'tesseract' => $this->tabela([['Texto', 90]]),
        ];

        Process::swap(new \Illuminate\Process\Factory());
        Process::fake(function (PendingProcess $processo) use ($respostas) {
            $this->rodados[] = $processo;
            $resposta = $respostas[in_array('--list-langs', $processo->command, true) ? '--list-langs' : $processo->command[0]];

            return $resposta instanceof \Closure ? $resposta() : $resposta;
        });
    }

    /** @return list<PendingProcess> */
    private function comandos(string $programa): array
    {
        return array_values(array_filter($this->rodados, fn (PendingProcess $p) => $p->command[0] === $programa));
    }

    /** @param list<string> $comando */
    private function depoisDe(string $opcao, array $comando): string
    {
        return $comando[array_search($opcao, $comando, true) + 1];
    }

    /** @param list<array{int, string, int, int, int}> $imagens */
    private function imagens(array $imagens): string
    {
        $linhas = ['page   num  type   width height color comp bpc  enc interp  object ID x-ppi y-ppi size ratio', str_repeat('-', 92)];

        foreach ($imagens as $i => [$pagina, $tipo, $largura, $altura, $pontos]) {
            $linhas[] = sprintf('%4d %5d %-7s %5d %5d  icc     3   8  jpeg   no       %3d  0 %5d %5d  179K 2.8%%', $pagina, $i, $tipo, $largura, $altura, 100 + $i, $pontos, $pontos);
        }

        return implode("\n", $linhas) . "\n";
    }

    /** @param list<array{0: string, 1: int, 2?: int, 3?: int, 4?: int}> $palavras */
    private function tabela(array $palavras): string
    {
        $linhas = ["level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext", "1\t1\t0\t0\t0\t0\t0\t0\t2480\t3508\t-1\t"];

        foreach ($palavras as $i => $p) {
            $linhas[] = implode("\t", [5, 1, $p[2] ?? 1, $p[3] ?? 1, $p[4] ?? 1, $i + 1, 0, 0, 10, 10, $p[1] . '.5', $p[0]]);
        }

        return implode("\n", $linhas) . "\n";
    }

    private function demorar(): never
    {
        $processo = new ProcessoDoSymfony(['tesseract']);
        $processo->setTimeout(1);

        throw new ProcessTimedOutException(new TempoEsgotado($processo, TempoEsgotado::TYPE_GENERAL), Process::result());
    }
}
