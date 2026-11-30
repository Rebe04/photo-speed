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
    /** @var list<CommandInterface> las peticiones que recibió, en orden */
    public array $commands = [];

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
        return $this->responds(['TextDetections' => $detections]);
    }

    /**
     * Encola una respuesta de IndexFaces con estas caras.
     *
     * @param  list<array<string, mixed>>  $faces  hechas con face()
     */
    public function indexes(array $faces): self
    {
        return $this->responds(['FaceRecords' => $faces, 'UnindexedFaces' => []]);
    }

    /**
     * Encola una respuesta de SearchFaces.
     *
     * @param  array<string, float>  $similarities  FaceId => similitud
     */
    public function finds(array $similarities = []): self
    {
        $matches = [];

        foreach ($similarities as $faceId => $similarity) {
            $matches[] = ['Similarity' => $similarity, 'Face' => ['FaceId' => $faceId]];
        }

        return $this->responds(['FaceMatches' => $matches]);
    }

    /**
     * Encola una respuesta vacía, como la de DeleteFaces o CreateCollection.
     */
    public function accepts(): self
    {
        return $this->responds([]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function responds(array $data): self
    {
        $this->handler->append(function (CommandInterface $command) use ($data): Result {
            $this->commands[] = $command;

            return new Result($data);
        });

        return $this;
    }

    /**
     * Encola un error de AWS, como el límite de peticiones por segundo.
     */
    public function fails(string $code = 'ThrottlingException', string $message = 'Rate exceeded'): self
    {
        $this->handler->append(function (CommandInterface $command) use ($code, $message): RekognitionException {
            $this->commands[] = $command;

            return new RekognitionException($message, $command, ['code' => $code, 'message' => $message]);
        });

        return $this;
    }

    public function lastCommand(): ?CommandInterface
    {
        return $this->handler->getLastCommand();
    }

    /**
     * Los nombres de las peticiones que recibió, en orden.
     *
     * @return list<string>
     */
    public function commandNames(): array
    {
        return array_map(fn (CommandInterface $command): string => $command->getName(), $this->commands);
    }

    /**
     * La petición de este nombre, la n-ésima (desde 0).
     */
    public function command(string $name, int $nth = 0): CommandInterface
    {
        $commands = array_values(array_filter($this->commands, fn (CommandInterface $command): bool => $command->getName() === $name));

        return $commands[$nth] ?? throw new \RuntimeException("No {$name} request number {$nth}.");
    }

    /**
     * Una cara registrada, como la entrega IndexFaces. Por defecto, en una
     * foto horizontal de 6000 px (versión para OCR de 1920 px): 0,05 de ancho
     * son 96 px.
     *
     * @param  array{left?: float, top?: float, width?: float, height?: float}  $box
     * @return array<string, mixed>
     */
    public static function face(string $faceId, float $sharpness = 90.0, array $box = []): array
    {
        $box = ['Width' => $box['width'] ?? 0.05, 'Height' => $box['height'] ?? 0.08, 'Left' => $box['left'] ?? 0.45, 'Top' => $box['top'] ?? 0.2];

        return [
            'Face' => ['FaceId' => $faceId, 'BoundingBox' => $box, 'ExternalImageId' => '1', 'Confidence' => 99.9],
            'FaceDetail' => ['BoundingBox' => $box, 'Confidence' => 99.9, 'Quality' => ['Brightness' => 70.0, 'Sharpness' => $sharpness]],
        ];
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
