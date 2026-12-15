<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;

Auth::requireAuth(); Gate::authorize('material_purchases.view');
$query=trim((string)($_GET['q']??''));
if(mb_strlen($query)<2) Response::json(['data'=>[]]);
$rows=Database::getInstance()->fetchAll(
    'SELECT id, accurate_code, name, unit_name FROM material_purchase_item_catalog
     WHERE is_active=1 AND (name LIKE :name_query OR accurate_code LIKE :code_query)
     ORDER BY CASE WHEN name LIKE :prefix_query THEN 0 ELSE 1 END, name LIMIT 20',
    ['name_query'=>'%'.$query.'%','code_query'=>'%'.$query.'%','prefix_query'=>$query.'%']
);
Response::json(['data'=>$rows]);
