<?php

try
{
    erLhcoreClassRestAPIHandler::validateRequest();

    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhstatistic', 'viewstatistic')) {
        throw new Exception('You do not have permission. `lhstatistic`, `viewstatistic` is required.');
    }

    $filterParams = erLhcoreClassSearchHandler::getParams(array(
        'module'        => 'chat',
        'module_file'   => 'agent_statistic',
        'format_filter' => true,
        'use_override'  => true,
        'uparams'       => $Params['user_parameters_unordered']
    ));

    // Only operators the API user can see in the back office statistic
    $visibleUsers = erLhcoreClassGroupUser::getConditionalUserFilter(erLhcoreClassRestAPIHandler::getUserId());

    if (!empty($visibleUsers)) {
        $visibleIds = $visibleUsers['filterin']['id'];
        $requested = isset($filterParams['filter']['filterin']['id']) ? array_intersect((array)$filterParams['filter']['filterin']['id'], $visibleIds) : $visibleIds;
        $filterParams['filter']['filterin']['id'] = empty($requested) ? array(-1) : array_values($requested);
    }

    $items = erLhcoreClassChatStatistic::getAgentStatistic(30, $filterParams['filter']);

    erLhcoreClassRestAPIHandler::outputResponse(
        array(
            'error'  => false,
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



