<x-mail::message>
# Time & Action: milestones that need attention

Hello {{ $name }},

<x-mail::table>
| Order | Milestone | Planned | Status |
|:------|:----------|:--------|:-------|
@foreach ($items as $item)
| {{ $item['order'] }} | {{ $item['name'] }} | {{ $item['planned'] }} | {{ $item['late'] > 0 ? $item['late'].' day(s) overdue' : 'due soon' }} |
@endforeach
</x-mail::table>

<x-mail::button :url="route('admin.ta.index')">
Open the T&A calendar
</x-mail::button>

Mark a milestone done, or move its date, from the order page. Overdue items are repeated every few days until then.
</x-mail::message>
