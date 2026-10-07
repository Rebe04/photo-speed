<?php

namespace Tests\Support;

use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Rekognition\Exception\RekognitionException;
use Aws\Rekognition\RekognitionClient;
use Aws\Result;

/**
 * Cliente real de Rekognition con las respuestas en cola: así se prueba la
 * petición que arma la app y cómo lee la respuesta, sin llamar a AWS.
 */
class FakeRekognition
{
    public function __construct(public readonly MockHandler $handler) {}

    /**
     * Reemplaza el cliente del contenedor por uno con respuestas en cola.
     */
    public static function bind(): self
    {
        $handler = new MockHandler;

        app()->instance(RekognitionClient::class, new RekognitionClient([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => ['key' => 'test', 'secret' => 'test'],
            // El SDK reintenta solo los errores pasajeros; aquí cada error encolado es uno.
            'retries' => 0,
            'handler' => $handler,
        ]));

        return new self($handler);
    }

    /**
     * Encola una respuesta de DetectText con estas detecciones.
     *
     * @param  list<array<string, mixed>>  $detections
     */
    public function detects(array $detections): self
    {
        $this->handler->append(new Result(['TextDetections' => $detections]));

        return $this;
    }

    /**
     * Encola un error de AWS, como el límite de peticiones por segundo.
     */
    public function fails(string $code = 'ThrottlingException'): self
    {
        $this->handler->append(fn (CommandInterface $command): RekognitionException => new RekognitionException(
            'Rate exceeded', $command, ['code' => $code],
        ));

        return $this;
    }

    public function lastCommand(): ?CommandInterface
    {
        return $this->handler->getLastCommand();
    }

    /**
     * Una palabra leída, como la entrega DetectText.
     *
     * @param  array{left?: float, top?: float, width?: float, height?: float}  $box
     * @return array<string, mixed>
     */
    public static function word(string $text, float $confidence = 99.5, array $box = []): array
    {
        return [
            'DetectedText' => $text,
            'Type' => 'WORD',
            'Confidence' => $confidence,
            'Geometry' => ['BoundingBox' => [
                'Width' => $box['width'] ?? 0.08,
                'Height' => $box['height'] ?? 0.05,
                'Left' => $box['left'] ?? 0.42,
                'Top' => $box['top'] ?? 0.51,
            ]],
        ];
    }

    /**
     * Una línea leída: repite las palabras que contiene.
     *
     * @return array<string, mixed>
     */
    public static function line(string $text, float $confidence = 99.5): array
    {
        return [...self::word($text, $confidence), 'Type' => 'LINE'];
    }
}
