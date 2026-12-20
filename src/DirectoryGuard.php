<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/**
 * Package-internal check that a configured directory is itself a plain directory.
 *
 * `is_link()` alone is not enough: a trailing separator makes POSIX `lstat()` follow a final
 * symlink, and PHP on Windows reports an NTFS junction as neither a link nor a directory.
 *
 * @internal
 */
final class DirectoryGuard
{
    public static function isPlainDirectory(string $path): bool
    {
        $trimmed = rtrim($path, '/\\');
        if ($trimmed === '' || str_ends_with($trimmed, ':')) {
            $trimmed = $path;
        }
        clearstatcache(true, $trimmed);
        if ($trimmed === '' || is_link($trimmed)) {
            return false;
        }
        $stat = @lstat($trimmed);

        return is_array($stat) && ($stat['mode'] & 0170000) === 0040000;
    }
}
