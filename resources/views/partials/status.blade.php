@php
    $styles = [
        'queued' => ['info', 'Queued'],
        'processing' => ['info', 'Processing'],
        'needs_review' => ['warn', 'Needs review'],
        'approved' => ['ok', 'Approved'],
        'ready' => ['ok', 'Ready'],
        'answered' => ['ok', 'Answered'],
        'no_match' => ['warn', 'Not in documents'],
        'rejected' => ['bad', 'Rejected'],
        'failed' => ['bad', 'Failed'],
    ];
    [$style, $label] = $styles[$status] ?? ['', ucfirst(str_replace('_', ' ', $status))];
@endphp
<span class="badge badge-{{ $style }}">{{ $label }}</span>
