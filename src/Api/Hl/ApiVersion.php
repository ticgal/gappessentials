<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials\Api\Hl;

/**
 * En qué versiones de la API de alto nivel se sirven las rutas de este plugin: la familia **v2** y solo la v2.
 *
 * GLPI 12 sirve además una v3.0 experimental y la pone como versión por defecto (`Router::API_VERSION`): un cliente que no
 * pida versión acaba en ella. La v3 cambia la forma de lo que ya existía (`team` de un ticket), así que unas rutas medidas
 * contra la v2 contestando dentro de una v3 darían un cuerpo mezclado. Mejor un 404 honesto. La 2.4 entra sola el día que
 * GLPI la publique, porque `RouteVersion` sirve mientras `INTRODUCED <= versión pedida < REMOVED`.
 */
final class ApiVersion
{
    public const INTRODUCED = '2.0';
    public const REMOVED = '3.0';
}
