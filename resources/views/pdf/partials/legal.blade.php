  {{-- Deux colonnes, comme la fiche d'origine : la société à gauche, le siège et les numéros à droite. --}}
  @php($company = config('remuneration.company'))
  <table class="legal"><tr>
    <td class="left">@foreach (array_slice($company, 0, 3) as $line){{ $line }}<br>@endforeach</td>
    <td>@foreach (array_slice($company, 3) as $line){{ $line }}<br>@endforeach</td>
  </tr></table>
