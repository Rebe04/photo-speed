<?php

namespace App\Payments;

use RuntimeException;

/**
 * Un aviso que no viene de la pasarela: sin firma o con una firma que no
 * corresponde.
 */
class InvalidWebhook extends RuntimeException {}
