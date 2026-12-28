  @font-face { font-family: 'Montserrat'; font-weight: 400; src: url('{{ $fonts }}/Montserrat-Regular.ttf'); }
  @font-face { font-family: 'Montserrat'; font-weight: 600; src: url('{{ $fonts }}/Montserrat-SemiBold.ttf'); }
  @font-face { font-family: 'Montserrat'; font-weight: 700; src: url('{{ $fonts }}/Montserrat-Bold.ttf'); }
  @page { margin: 28px 36px 90px 110px; }
  body { font-family: 'Montserrat', sans-serif; font-size: 11px; color: #111; }
  /* L'image fait 243 × 2500 : à 70 px de large, une copie couvre 720 px de haut, et la page
     A4 en mesure 1 123. Deux copies empilées, pour ne pas étirer les lettres. */
  .watermark { position: fixed; left: -100px; top: -28px; width: 70px; }
  .watermark-next { top: 692px; }
  /* ⚠️ dompdf place un bloc fixe d'après son HAUT : à -70 px, seule la première ligne tenait
     dans la page et le reste tombait dessous (corrigé le 2026-10-02). Deux colonnes égales,
     décalées vers la droite comme sur la fiche d'origine. */
  .legal { position: fixed; bottom: -20px; left: 50px; width: 620px; font-size: 8.5px; color: #222; table-layout: fixed; border-collapse: collapse; }
  .legal td { width: 310px; vertical-align: top; padding: 0; }
  .legal td.left { padding-right: 12px; }
