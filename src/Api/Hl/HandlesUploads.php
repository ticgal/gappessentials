<?php

/**
 * -------------------------------------------------------------------------
 * Gapp Essentials 4 plugin for GLPI (partly from Gapp eXtended)
 * Copyright (C) 2019 - 2026 by TICGAL.


 * https://www.tic.gal/
 * -------------------------------------------------------------------------
 * LICENSE
 * This file is part of the Gapp eXtended plugin.
 * Gapp eXtended plugin is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 * Gapp eXtended plugin is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with Gapp eXtended. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @package   Gapp eXtended
 * @author    the TICGAL team
 * @copyright Copyright (c) 2021-2025 TICGAL team
 * @license   AGPL License 3.0 or (at your option) any later version
 *            http://www.gnu.org/licenses/agpl-3.0-standalone.html
 * @link      https://www.tic.gal/
 * @since     2026
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials\Api\Hl;

use GLPIUploadHandler;

/**
 * Recoger ficheros de `$_FILES` en un controlador de la API v2.
 *
 * Existe por **una línea**, y esa línea es la que convierte un 500 en un 201: `$_FILES = [];` al
 * terminar. `GLPIUploadHandler` **mueve** el fichero temporal, y un middleware de respuesta de GLPI
 * (`DebugResponseMiddleware` → `isAPI()` → `Request::createFromGlobals()`) reconstruye la petición
 * desde las globales **después** del controlador; si `$_FILES` sigue apuntando al temporal ya
 * movido, Symfony lanza `FileNotFoundException` y la respuesta sale **500 con el trabajo ya hecho**.
 *
 * Es el tipo de detalle que se olvida la segunda vez que se escribe, así que se escribe una sola.
 */
trait HandlesUploads
{
    /**
     * Pasa lo que haya en `$_FILES` por el manejador de GLPI y **vacía la global**.
     *
     * @return array{names: list<string>, prefixes: list<string>, original_names: list<string>, errors: list<string>}
     */
    protected function moveUploadedFiles(): array
    {
        $names          = [];
        $prefixes       = [];
        $original_names = [];
        $errors         = [];

        foreach (array_keys($_FILES) as $field) {
            // Prefijo aleatorio por fichero, como hacía la v1: dos usuarios que suban `foto.jpg` a
            // la vez no se pisan.
            $random = uniqid('', true);
            if (is_array($_FILES[$field]['name'])) {
                foreach ($_FILES[$field]['name'] as &$name) {
                    $original_names[] = (string) $name;
                    $name             = $random . $name;
                }
                unset($name);
            } else {
                $original_names[]       = (string) $_FILES[$field]['name'];
                $_FILES[$field]['name'] = $random . $_FILES[$field]['name'];
            }

            foreach (GLPIUploadHandler::uploadFiles(['name' => $field, 'print_response' => false]) as $result) {
                foreach ($result as $file) {
                    if (isset($file->error)) {
                        // El error se recoge y se devuelve; no se traga ni se escribe en un log.
                        $errors[] = (string) $file->error;
                        continue;
                    }
                    $names[]    = $file->name;
                    $prefixes[] = $file->prefix;
                }
            }
        }

        $_FILES = [];

        return [
            'names'          => $names,
            'prefixes'       => $prefixes,
            'original_names' => $original_names,
            'errors'         => $errors,
        ];
    }
}
