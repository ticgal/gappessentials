<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use RuntimeException;

/**
 * Una respuesta que no es la buena, lanzada desde donde vive la lógica y traducida en la ruta ({@see Api\Hl\TranslatesProblems}).
 * Una ruta de la API de alto nivel tiene que **devolver** su respuesta: un `exit` se salta la tubería del núcleo.
 */
final class ApiProblem extends RuntimeException
{
    /**
     * @param int    $status   el código HTTP
     * @param string $api_code el código de la API, `ERROR_*`
     * @param string $detail   qué pasó, en el idioma del usuario
     */
    public function __construct(public readonly int $status, public readonly string $api_code, string $detail = '')
    {
        parent::__construct($detail);
    }

    /** Lo que no se puede ver se contesta como lo que no existe. */
    public static function notFound(string $detail = ''): self
    {
        return new self(404, 'ERROR_ITEM_NOT_FOUND', $detail);
    }

    public static function forbidden(string $detail = ''): self
    {
        return new self(403, 'ERROR_RIGHT_MISSING', $detail);
    }

    public static function invalid(string $detail): self
    {
        return new self(400, 'ERROR_INVALID_PARAMETER', $detail);
    }
}
