{{-- React carga estas listas después; sin JavaScript no habría ningún enlace --}}
<noscript>
    <main>
        <h1>{{ Str::before($title, ' |') }}</h1>
        @foreach ($lists as $list)
            <section>
                @if ($list['title'])
                    <h2>{{ $list['title'] }}</h2>
                @endif
                <ul>
                    @foreach ($list['links'] as $link)
                        <li><a href="{{ $link['url'] }}">{{ $link['title'] }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </main>
</noscript>
