<?php

namespace App\Battles;

use RuntimeException;

/** A battle action that isn't allowed right now; the message is shown to the player. */
class BattleError extends RuntimeException {}
