# Changelog

## 0.2.0

- Página com imagem grande e pouco texto, como a digitalizada com cabeçalho e rodapé do diário, também passa pelo OCR (`letras_com_imagem` e `parte_da_folha`). Antes era tomada por página de texto.
- Novo programa `pdfimages`, do mesmo `poppler-utils`; sem ele, vale só a regra das poucas letras.

## 0.1.0

- `LeitorDePdf`: texto de cada página do PDF, com o Tesseract só nas que são imagem.
- Confiança da leitura por página e motivo do que não foi lido.
