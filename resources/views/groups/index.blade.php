@extends('layouts.app')

@section('title', 'Groups')

@section('content')
    <section class="page-heading"><p class="eyebrow">SEGMENTATION</p><h1>Groups & tags</h1><p class="subtext">Groups are created from contact tags. Overlapping group selections will be de-duplicated when we add multi-group campaigns.</p></section>
    <section class="card table-card">
        <div class="table-wrap"><table><thead><tr><th>GROUP</th><th>CONTACTS</th><th>ELIGIBLE</th><th>EXCLUDED</th></tr></thead><tbody>
            @forelse ($groups as $group)
                <tr><td><span class="tag">{{ $group['name'] }}</span></td><td>{{ number_format($group['contacts']) }}</td><td>{{ number_format($group['eligible']) }}</td><td>{{ number_format($group['contacts'] - $group['eligible']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty-cell">No tags yet. Add comma-separated tags to contacts to create audience groups.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
@endsection
