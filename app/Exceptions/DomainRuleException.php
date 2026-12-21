<?php

namespace App\Exceptions;

use RuntimeException;

/** Violação de regra de negócio: mensagem segura para exibir ao usuário. */
class DomainRuleException extends RuntimeException {}
