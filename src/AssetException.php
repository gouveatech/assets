<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use RuntimeException;

/** A safe, path-free failure from asset compilation, publication or resolution. */
class AssetException extends RuntimeException
{
}
