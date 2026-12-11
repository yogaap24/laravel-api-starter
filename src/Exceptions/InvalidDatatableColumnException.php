<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Exceptions;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * A search / filter / sort / date column the datatable() macro refuses to use.
 *
 * The message is identical for unknown, malformed and hidden names, so it never confirms that a
 * hidden column exists.
 */
final class InvalidDatatableColumnException extends UnprocessableEntityHttpException
{
    /**
     * Invalid UTF-8 is scrubbed: the name comes from the query string and must survive json_encode()
     * in the host's error response.
     */
    public static function forColumn(string $name): self
    {
        return new self(sprintf('The column [%s] cannot be used to search, filter or sort.', mb_scrub($name, 'UTF-8')));
    }
}
