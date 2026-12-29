{{-- Le devis d'une réservation : l'habillage de la fiche de rémunération, les lignes de QuoteLines,
     puis pour un abonnement son calendrier de passage (QuoteCalendar) sur une page à part. --}}
<!doctype html>
<html lang="fr"><head><meta charset="utf-8">
<style>
  @include('pdf.partials.styles')
  h1 { font-size: 17px; font-weight: 700; margin: 18px 0 14px; }
  table.a { width: 100%; border-collapse: collapse; margin-top: 18px; table-layout: fixed; }
  table.a td { width: 70%; border: 1px solid #333; padding: 7px 8px; vertical-align: top; overflow-wrap: break-word; white-space: pre-line; }
  table.a td.label { width: 30%; }
  table.a tr.strong td { font-weight: 700; background: #1e6e4a; color: #fff; }
  .calendar-page { page-break-before: always; }
  table.months { width: 100%; border-collapse: collapse; table-layout: fixed; }
  table.months > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 8px 14px 0; }
  table.months > tbody > tr > td.right { padding: 0 0 14px 8px; }
  table.month { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.month th { font-size: 8.5px; font-weight: 600; color: #555; padding: 2px 0; }
  table.month th.name { font-weight: 700; font-size: 12px; color: #111; text-align: left; padding-bottom: 5px; }
  table.month td { height: 27px; border: 1px solid #ddd; padding: 2px 0; text-align: center; vertical-align: middle; font-size: 9px; line-height: 1.15; color: #888; }
  table.month td.empty { border: none; }
  table.month td.on { background: #1e6e4a; border-color: #fff; color: #fff; font-weight: 700; }
  table.month td.on span { font-size: 7.5px; font-weight: 400; }
  .legend { margin-top: 4px; font-size: 9.5px; color: #444; }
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

  @if ($calendar)
    @foreach (array_chunk($calendar['months'], 6) as $months)
      <div class="calendar-page">
        <img src="{{ $logo }}" alt="KOKA" style="height: 56px">
        <h1>CALENDRIER DE PASSAGE</h1>
        <p><b>N° :</b> {{ $number }}<br>{{ $calendar['summary'] }}</p>

        <table class="months"><tbody>
          @foreach (array_chunk($months, 2) as $pair)
            <tr>
              @foreach ($pair as $month)
                <td @class(['right' => $loop->last && $loop->count === 2])><table class="month">
                  <tr><th class="name" colspan="7">{{ $month['name'] }}</th></tr>
                  <tr>@foreach (['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'] as $name)<th>{{ $name }}</th>@endforeach</tr>
                  @foreach ($month['weeks'] as $week)
                    <tr>
                      @foreach ($week as $cell)
                        @if ($cell === null)<td class="empty"></td>
                        @elseif ($cell['label'])<td class="on">{{ $cell['day'] }}<br><span>{{ $cell['label'] }}</span></td>
                        @else<td>{{ $cell['day'] }}</td>
                        @endif
                      @endforeach
                    </tr>
                  @endforeach
                </table></td>
              @endforeach
              @if (count($pair) === 1)<td></td>@endif
            </tr>
          @endforeach
        </tbody></table>

        <p class="legend">En vert, les jours de course ; J1 est la première journée.@if ($calendar['makeup']) « Rattr. » : journée de rattrapage.@endif Ce calendrier est une estimation.</p>
      </div>
    @endforeach
  @endif

  @include('pdf.partials.legal')
</body></html>
