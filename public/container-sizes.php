<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Response;

Auth::requireAuth();
Gate::authorizeAny(['master.view', 'stock.view']);
Response::redirect('/stock.php?tab=settings');
