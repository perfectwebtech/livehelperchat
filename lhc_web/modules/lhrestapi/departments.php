<?php

try
{
    erLhcoreClassRestAPIHandler::validateRequest();

    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhdepartment', 'list')) {
        throw new Exception('You do not have permission. `lhdepartment`, `list` is required.');
    }

    $filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'chat', 'module_file' => 'departments_search', 'format_filter' => true, 'use_override' => true));

    $manageable = erLhcoreClassRestAPIHandler::getManageableDepartments();

    if ($manageable !== true) {
        $requested = isset($filterParams['filter']['filterin']['id']) ? array_intersect((array)$filterParams['filter']['filterin']['id'], $manageable) : $manageable;
        $filterParams['filter']['filterin']['id'] = empty($requested) ? array(-1) : array_values($requested);
    }

    $items = erLhcoreClassModelDepartament::getList(array_merge($filterParams['filter'],array('limit' => false)));

    erLhcoreClassRestAPIHandler::outputResponse(array
        (
            'error' => false,
            'result' => array_values($items)
        )
    );

} catch (Exception $e) {
    if (http_response_code() === 200) { http_response_code(400); } // keep 401/403 set by the validator
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}

exit();

