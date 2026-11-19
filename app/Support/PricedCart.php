<?php

namespace App\Support;

/**
 * El carrito validado por el servidor (1.13): lo que se puede comprar, con
 * sus precios, y lo que se quitó y por qué.
 */
final readonly class PricedCart
{
    /**
     * @param  list<CartLine>  $lines
     * @param  list<array{id: string, type: string, bib: string|null, person: int|null, reason: string}>  $removed  con el id del carrito del navegador
     */
    public function __construct(
        public array $lines,
        public array $removed,
    ) {}

    public function total(): int
    {
        return array_sum($this->prices());
    }

    /**
     * El precio de cada línea, en su orden.
     *
     * @return list<int>
     */
    public function prices(): array
    {
        return array_map(fn (CartLine $line): int => $line->price, $this->lines);
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    /**
     * Resumen de lo que se va a cobrar. El resumen que vio el comprador
     * viaja con la confirmación: si cambió (cerró la preventa, se ocultó una
     * foto), no se cobra otra cosa sin mostrarla antes.
     */
    public function quote(): string
    {
        $lines = array_map(fn (CartLine $line): string => "{$line->key()}={$line->price}", $this->lines);
        sort($lines);

        return hash('sha256', implode('|', $lines));
    }
}
