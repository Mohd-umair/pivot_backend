<x-mail::message>
# Compliance alerts, {{ $date }}

Hello {{ $cell($digest->recipientName) }},

These items need attention for **{{ $cell($digest->scope) }}**.

@foreach ($digest->sections as $section)
## {{ $section['title'] }} ({{ $section['total'] }})

{{ $section['note'] }}

<x-mail::table>
| Employee no | Name | @if ($digest->allProjects)Project | @endif Item | Due | Status |
|:--|:--|@if ($digest->allProjects):--|@endif:--|:--|:--|
@foreach ($section['items'] as $item)
| [{{ $cell($item['employee_no']) }}]({{ $item['url'] }}) | {{ $cell($item['full_name']) }} | @if ($digest->allProjects){{ $cell($item['project'] ?? '-') }} | @endif{{ $cell($item['label']) }} | {{ $day($item['due_on']) }} | {{ $item['overdue'] ? '⛔' : '⚠️' }} {{ $item['status'] }} |
@endforeach
</x-mail::table>

@if ($section['total'] > count($section['items']))
Showing the first {{ count($section['items']) }} of {{ $section['total'] }}. Open the app for the full list.
@endif

@endforeach
<x-mail::button :url="$digest->appUrl . '/dashboard'">
Open the dashboard
</x-mail::button>

You receive this email because of a role assigned to you in {{ config('app.name') }}. Administrators change who receives which alert under Administration, Settings, Alert rules.
</x-mail::message>
