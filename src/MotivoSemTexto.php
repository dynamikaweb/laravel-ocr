<?php

namespace DynamikaSolucoesWeb\Ocr;

enum MotivoSemTexto: string
{
    case EM_BRANCO = 'em_branco';
    case ILEGIVEL = 'ilegivel';
    case OCR_INDISPONIVEL = 'ocr_indisponivel';
    case PASSOU_DO_LIMITE = 'passou_do_limite';
    case DEMOROU = 'demorou';
    case FALHOU = 'falhou';

    public function label(): string
    {
        return match ($this) {
            self::EM_BRANCO => 'não tem texto',
            self::ILEGIVEL => 'não deu para ler com segurança',
            self::OCR_INDISPONIVEL => 'a leitura de imagem não está instalada no servidor',
            self::PASSOU_DO_LIMITE => 'passou do limite de páginas lidas por imagem',
            self::DEMOROU => 'a leitura demorou demais',
            self::FALHOU => 'a página tem defeito e não pôde ser lida',
        };
    }

    public function valeTentarDeNovo(): bool
    {
        return in_array($this, [self::OCR_INDISPONIVEL, self::DEMOROU], true);
    }
}
