<?php

namespace App\Actions\Home;

/**
 * Props de la página de inicio (resources/js/pages/welcome.tsx).
 *
 * Las secciones dinámicas leen de fuentes que hoy están vacías: los eventos,
 * las fotos de «Instantes» y el contador se llenan con los eventos publicados
 * (tareas 1.4 y 1.12). Mientras estén vacías, la página muestra su estado
 * vacío o las oculta. Nunca se rellenan con datos de ejemplo: esos viven solo
 * en /styleguide y en DemoSeeder.
 */
class GetHomePageData
{
    /**
     * @return array{
     *     hero: array{image: array<string, mixed>, exposure: ?string, focal: array{float, float}, caption: ?string}|null,
     *     events: list<array<string, mixed>>,
     *     how: array{image: array<string, mixed>, bib: string}|null,
     *     moments: list<array<string, mixed>>,
     *     stats: array{photos: int, events: int}|null,
     *     photoPrice: int|null,
     * }
     */
    public function handle(): array
    {
        return [
            'hero' => $this->hero(),
            'events' => $this->recentEvents(),
            'how' => null,
            'moments' => $this->moments(),
            'stats' => $this->stats(),
            'photoPrice' => null,
        ];
    }

    /**
     * Foto configurada en config/photospeed.php. Sin foto, alt o crédito, el
     * hero usa el respaldo del repositorio (visor sobre grafito).
     *
     * @return array{image: array<string, mixed>, exposure: ?string, focal: array{float, float}, caption: ?string}|null
     */
    private function hero(): ?array
    {
        /** @var array{src: ?string, srcset: ?string, width: int, height: int, alt: ?string, credit: ?string, exposure: ?string, caption: ?string, focal: array{float, float}} $config */
        $config = config('photospeed.hero');

        if (blank($config['src']) || blank($config['alt']) || blank($config['credit'])) {
            return null;
        }

        return [
            'image' => [
                'src' => $config['src'],
                'srcSet' => $config['srcset'] ?: "{$config['src']} {$config['width']}w",
                'width' => $config['width'],
                'height' => $config['height'],
                'maxWidth' => $config['width'],
                'alt' => $config['alt'],
                'credit' => ['author' => $config['credit']],
            ],
            'exposure' => $config['exposure'] ?: null,
            'focal' => $config['focal'],
            'caption' => $config['caption'] ?: null,
        ];
    }

    /**
     * Eventos publicados más recientes de todos los deportes.
     *
     * @return list<array<string, mixed>>
     */
    private function recentEvents(): array
    {
        // Se conecta con la tabla de eventos en las tareas 1.4 y 1.12.
        return [];
    }

    /**
     * Fotos destacadas de «Instantes», cada una con su crédito.
     *
     * @return list<array<string, mixed>>
     */
    private function moments(): array
    {
        // Se conecta con las fotos publicadas cuando exista la tabla (tarea 1.9).
        return [];
    }

    /**
     * Fotos publicadas y eventos. Se oculta si está apagado en la
     * configuración o si todavía no hay fotos.
     *
     * @return array{photos: int, events: int}|null
     */
    private function stats(): ?array
    {
        $photos = $this->publishedPhotoCount();

        if (! config('photospeed.show_home_stats') || $photos === 0) {
            return null;
        }

        return ['photos' => $photos, 'events' => count($this->recentEvents())];
    }

    private function publishedPhotoCount(): int
    {
        // Se conecta con las fotos publicadas cuando exista la tabla (tarea 1.9).
        return 0;
    }
}
