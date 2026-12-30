dynamikasolucoesweb/laravel-ocr
===============================

Texto de PDF para sistemas Laravel. O que já é texto no arquivo é lido direto; só as páginas que são imagem passam pelo [Tesseract](https://github.com/tesseract-ocr/tesseract). Tudo roda no próprio servidor: nenhum documento sai dele e não há chave nem custo por página.

> **Versão inicial (0.x):** ainda pode mudar. Conferido com o Tesseract 5.5 e o Poppler 26.12 em páginas digitalizadas simuladas, e com o Tesseract 5.3 em 7 diários oficiais de verdade (114 páginas). Falta conferir no servidor. A suíte usa respostas simuladas dos programas.

Requer PHP 8.3+ e Laravel 12 ou 13. Tabelas, fila, telas e busca ficam no sistema.

## Instalação

```bash
composer require dynamikasolucoesweb/laravel-ocr
```

## Programas

No Debian e no Ubuntu, também na imagem do Docker:

```bash
apt-get install -y poppler-utils tesseract-ocr tesseract-ocr-por
```

Sem o Tesseract, as páginas com texto continuam sendo lidas e as de imagem voltam com o motivo `OCR_INDISPONIVEL`.

## Uso

```php
use DynamikaSolucoesWeb\Ocr\LeitorDePdf;
use DynamikaSolucoesWeb\Ocr\SituacaoDoPdf;

$leitura = app(LeitorDePdf::class)->ler($caminho);

if ($leitura->situacao === SituacaoDoPdf::LIDO) {
    foreach ($leitura->paginas as $pagina) {
        $pagina->numero;
        $pagina->texto;
        $pagina->origem;     // PDF, OCR ou null
        $pagina->confianca;  // 0 a 100, só no OCR
        $pagina->motivo;     // por que faltou texto, ou null
    }
}
```

| Na leitura | O que traz |
|---|---|
| `situacao` | `LIDO`, `PEDE_SENHA`, `COM_DEFEITO` ou `SEM_LEITOR` (falta o Poppler) |
| `texto()` | O texto de todas as páginas |
| `lidasPorMaquina()` | As páginas que vieram do OCR; a tela deve avisar |
| `semTexto()` | As páginas com algum motivo |
| `valeTentarDeNovo()` | Se a falta foi do servidor, e não do documento |

`ler($caminho, $aoLerPagina)` chama a função a cada página, para mostrar o andamento. `ocrDisponivel()` diz se o Tesseract e o idioma estão instalados.

Cada página lida por imagem levou de 1 a 6 segundos nos testes: chame na fila longa, um arquivo por vez, com `timeout` do job folgado.

## Configuração

```bash
php artisan vendor:publish --tag=ocr-config
```

| Chave | Padrão | Para que serve |
|---|---|---|
| `idioma` | `por` | Idioma do Tesseract |
| `pontos` | 300 | Resolução da imagem, em pontos por polegada |
| `maior_lado` | 5000 | Em pixels; folha grande, como planta, é lida com menos pontos |
| `letras_que_bastam` | 50 | Página com menos letras que isso passa pelo OCR |
| `letras_com_imagem` | 1000 | Página com imagem grande e menos letras que isso também passa pelo OCR |
| `parte_da_folha` | 0.3 | Quanto da folha a imagem ocupa para ser grande, de 0 a 1 |
| `confianca_minima` | 50 | Abaixo disso, o texto é descartado como `ILEGIVEL` |
| `paginas_por_arquivo` | 300 | Máximo de páginas lidas por imagem em cada arquivo |
| `tempo_por_pagina` | 60 | Em segundos, para cada programa |
| `processadores` | 1 | Quantos o Tesseract pode ocupar |
| `programas` | | Caminhos, também por `OCR_TESSERACT`, `OCR_PDFTOTEXT`, `OCR_PDFINFO`, `OCR_PDFTOPPM` e `OCR_PDFIMAGES` |

## O que saber

- O PDF nunca é alterado, e a imagem da página não é gravada em disco: vai direto de um programa ao outro.
- O texto lido tem os mesmos dados do documento. Sigilo, acesso e eliminação valem para ele também, e isso é com o sistema.
- **A confiança mostra a qualidade.** Nos testes, página limpa ficou em 96, com quase todas as palavras certas, mesmo deitada ou de cabeça para baixo. Torta, suja ou de fax ficou entre 73 e 77, com cerca de um quarto das palavras erradas: serve para busca, não para copiar número nem valor.
- Letra à mão não é lida com segurança.
- Página digitalizada com cabeçalho, rodapé ou carimbo em texto passa pelo OCR se a imagem for grande. O texto da imagem só substitui o do arquivo se trouxer pelo menos 20% mais letras.
- Página digitalizada que já tem a camada de texto de outro OCR, com 1.000 letras ou mais, fica com o texto que veio no arquivo.
- Arquivo com senha não é aberto.

## Testes

```bash
composer install
vendor/bin/phpunit
```
