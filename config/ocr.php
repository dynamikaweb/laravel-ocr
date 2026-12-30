<?php

return [
    'idioma' => 'por',
    'pontos' => 300,
    'maior_lado' => 5000,
    'letras_que_bastam' => 50,
    'letras_com_imagem' => 1000,
    'parte_da_folha' => 0.3,
    'confianca_minima' => 50,
    'paginas_por_arquivo' => 300,
    'tempo_por_pagina' => 60,
    'processadores' => 1,
    'programas' => [
        'tesseract' => env('OCR_TESSERACT', 'tesseract'),
        'pdftotext' => env('OCR_PDFTOTEXT', 'pdftotext'),
        'pdfinfo' => env('OCR_PDFINFO', 'pdfinfo'),
        'pdftoppm' => env('OCR_PDFTOPPM', 'pdftoppm'),
        'pdfimages' => env('OCR_PDFIMAGES', 'pdfimages'),
    ],
];
