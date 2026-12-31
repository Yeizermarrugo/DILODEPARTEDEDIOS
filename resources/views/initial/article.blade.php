{{-- Mismas clases que DevocionalDetailsPage.tsx para que React lo reemplace sin que se note.
     Con `npm run dev` los estilos llegan por JavaScript: se oculta para no mostrarlo sin formato. --}}
<div class="dd-page" data-initial-content @if (Vite::isRunningHot()) hidden @endif>
    <a href="{{ $backUrl }}" class="dd-back-btn">
        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg> Atrás
    </a>
    <div class="dd-hero">
        @if ($coverStyle)
            <div class="dd-hero__bg dd-hero__bg--initial" style="{{ $coverStyle }}" aria-hidden="true"></div>
        @endif
        <div class="dd-hero__overlay" aria-hidden="true"></div>
    </div>
    <div class="dd-hero__title-wrapper">
        <h1 class="dd-hero__title">{{ $title }}</h1>
    </div>
    <div class="dd-body">
        <div class="dd-content">
            {{-- Reserva el hueco de TextToSpeechButton.tsx: mismos controles, invisibles, para que se partan igual en cada celular --}}
            <div class="dd-initial-toolbar" aria-hidden="true">
                <button type="button" tabindex="-1" disabled><span>▶️</span></button>
                <select tabindex="-1" disabled>
                    <option>Alonso (América)</option>
                    <option>Paloma (América)</option>
                </select>
                <button type="button" tabindex="-1" disabled>x1</button>
            </div>
            <article class="dd-article" lang="es">
                {{-- Limpio con HTMLPurifier en InitialHtml --}}
                <div class="dd-reading-content">{!! $body !!}</div>
            </article>
            <footer class="dd-footer">
                <div class="dd-byline">
                    @if ($author)
                        <span class="dd-byline__author">{{ $author }}</span>
                    @endif
                    @if ($date)
                        <time class="dd-byline__date">{{ $date }}</time>
                    @endif
                </div>
            </footer>
            @if ($links)
                <nav class="study-nav" aria-label="Más publicaciones">
                    <div class="study-nav__buttons">
                        @foreach ($links as $link)
                            <a href="{{ $link['url'] }}" class="study-nav__btn">{{ $link['label'] }}</a>
                        @endforeach
                    </div>
                </nav>
            @endif
        </div>
    </div>
</div>
