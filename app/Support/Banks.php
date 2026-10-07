<?php

namespace App\Support;

/**
 * Bancos para liquidaciones por transferencia (config/photospeed.php).
 */
class Banks
{
    /**
     * @return array<string, string> clave estable => nombre visible
     */
    public static function all(): array
    {
        $banks = [];

        foreach (config()->array('photospeed.banks') as $key => $name) {
            $banks[(string) $key] = (string) $name;
        }

        return $banks;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * Si la clave ya no existe en la config, se muestra la clave.
     */
    public static function name(string $key): string
    {
        return self::all()[$key] ?? $key;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::all() as $key => $name) {
            $options[] = ['value' => $key, 'label' => $name];
        }

        return $options;
    }
}
