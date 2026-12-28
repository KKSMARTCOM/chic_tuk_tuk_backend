{{-- Le devis d'une réservation : l'habillage de la fiche de rémunération, les lignes de QuoteLines. --}}
<!doctype html>
<html lang="fr"><head><meta charset="utf-8">
<style>
  @include('pdf.partials.styles')
  h1 { font-size: 17px; font-weight: 700; margin: 18px 0 14px; }
  table.a { width: 100%; border-collapse: collapse; margin-top: 18px; table-layout: fixed; }
  table.a td { width: 70%; border: 1px solid #333; padding: 7px 8px; vertical-align: top; overflow-wrap: break-word; white-space: pre-line; }
  table.a td.label { width: 30%; }
  table.a tr.strong td { font-weight: 700; background: #1e6e4a; color: #fff; }
</style></head>
<body>
  @include('pdf.partials.watermark')

  <img src="{{ $logo }}" alt="KOKA" style="height: 56px">
  <h1>DEVIS RÉSERVATION CHIC TUK-TUK</h1>
  <div>
    <b>N° :</b> {{ $number }}
    @if ($clientName)<br><b>Client :</b> {{ $clientName }}@endif
    @if ($phone)<br><b>Téléphone :</b> {{ $phone }}@endif
  </div>

  <table class="a">
    @foreach ($lines as $line)
      <tr @class(['strong' => $line['strong']])><td class="label">{{ $line['label'] }}</td><td>{{ $line['value'] }}</td></tr>
    @endforeach
  </table>

  <p style="margin-top: 24px">Fait à {{ config('remuneration.city') }}, le {{ $issuedAt->format('d/m/Y') }} à {{ $issuedAt->format('H:i') }}</p>

  @include('pdf.partials.legal')
</body></html>
