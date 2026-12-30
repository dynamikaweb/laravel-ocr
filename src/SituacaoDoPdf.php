<?php

namespace DynamikaSolucoesWeb\Ocr;

enum SituacaoDoPdf: string
{
    case LIDO = 'lido';
    case PEDE_SENHA = 'pede_senha';
    case COM_DEFEITO = 'com_defeito';
    case SEM_LEITOR = 'sem_leitor';
}
