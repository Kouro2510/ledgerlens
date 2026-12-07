{{-- Reloads the page once the queued job has finished. Usage: @include('partials.poll', ['url' => ...]) --}}
@push('scripts')
    <script>
        (function () {
            const url = @json($url);
            const timer = setInterval(async function () {
                try {
                    const response = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (response.ok && !(await response.json()).pending) {
                        clearInterval(timer);
                        window.location.reload();
                    }
                } catch (e) {
                    // network hiccup: keep polling
                }
            }, 2500);
        })();
    </script>
@endpush
