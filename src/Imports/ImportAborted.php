<?php

namespace BrendonPietro\AdminPanel\Imports;

use RuntimeException;

/**
 * Rolls back an all-or-nothing import that found rows with errors.
 */
final class ImportAborted extends RuntimeException {}
