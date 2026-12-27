<?php

erLhcoreClassRestAPIHandler::setHeaders();

if (isset($_POST['data'])) {
    $auditOptions = erLhcoreClassModelChatConfig::fetch('audit_configuration');
    $data = (array)$auditOptions->data;

    if (isset($data['log_js']) && $data['log_js'] == 1) {
        $dataLog = json_decode($_POST['data'], true);

        $referrer = '';
        if (isset($_SERVER['HTTP_REFERER']) && !empty($_SERVER['HTTP_REFERER'])) {
            $referrer .= 'R: ' . $_SERVER['HTTP_REFERER'] . "\n";
        }

        if (isset($dataLog['location']) && !empty($dataLog['location'])) {
            $referrer .= 'L: ' . $dataLog['location'] . "\n";
        }

        if (session_status() == 2 && erLhcoreClassUser::instance()->isLogged()) {
            $referrer .= "User ID: " . erLhcoreClassUser::instance()->getUserID() . "\n";
        }

        $messageLog = $referrer . erLhcoreClassIPDetect::getIP() . "\n" . trim((isset($dataLog['message']) ? $dataLog['message'] : '') . "\n" . json_decode($dataLog['stack'],true));

        erLhcoreClassLog::write($messageLog,
            ezcLog::SUCCESS_AUDIT,
            array(
                'source' => 'lhc',
                'category' => 'js',
                'line' => (isset($dataLog['line']) ? (int)$dataLog['line'] : 0),
                'file' => (isset($dataLog['file']) ? $dataLog['file'] : ''),
                'object_id' => isset($dataLog['column']) ? (int)$dataLog['column'] : 0
            )
        );
    }
} else {
    // Content-Security-Policy violation reports (report-uri), see site.csp
    $cspSettings = erConfigClassLhConfig::getInstance()->getSetting('site', 'csp', false);
    $cspEnabled = !is_array($cspSettings) || !isset($cspSettings['enabled']) || !empty($cspSettings['enabled']);
    $logViolations = !is_array($cspSettings) || !isset($cspSettings['log_violations']) || !empty($cspSettings['log_violations']);

    if ($cspEnabled && $logViolations) {
        $rawInput = file_get_contents('php://input', false, null, 0, 16384);
        $reportData = $rawInput !== false && $rawInput !== '' ? json_decode($rawInput, true) : null;

        if (is_array($reportData) && isset($reportData['csp-report']) && is_array($reportData['csp-report'])) {
            $report = $reportData['csp-report'];
            $user_id = 0;

            if (session_status() == 2 && erLhcoreClassUser::instance()->isLogged()) {
                $user_id = erLhcoreClassUser::instance()->getUserID();
            }

            $file = '';
            if (isset($report['source-file']) && $report['source-file'] !== '') {
                $file = (string)$report['source-file'];
            } elseif (isset($report['document-uri']) && $report['document-uri'] !== '') {
                $file = (string)$report['document-uri'];
            }

            erLhcoreClassLog::write(
                json_encode(array(
                    'ip' => erLhcoreClassIPDetect::getIP(),
                    'user_id' => $user_id,
                    'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
                    'csp-report' => $report,
                ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                ezcLog::SUCCESS_AUDIT,
                array(
                    'source' => 'lhc',
                    'category' => 'csp',
                    'line' => isset($report['line-number']) ? (int)$report['line-number'] : 0,
                    'file' => mb_substr($file, 0, 250),
                    'object_id' => isset($report['column-number']) ? (int)$report['column-number'] : 0
                )
            );
        }

        http_response_code(204);
    }
}

exit;
?>