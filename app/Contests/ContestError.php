<?php

namespace App\Contests;

use RuntimeException;

/** A contest action that isn't allowed right now; the message is shown to the player. */
class ContestError extends RuntimeException {}
