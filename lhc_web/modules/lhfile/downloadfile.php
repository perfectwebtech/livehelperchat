<?php

session_write_close();

try {
	$file = erLhcoreClassModelChatFile::fetch((int)$Params['user_parameters']['file_id']);
	$hash = $Params['user_parameters']['hash'];

	if ($file instanceof erLhcoreClassModelChatFile && is_string($hash) && $hash !== '' && is_string($file->security_hash) && $file->security_hash !== '' && hash_equals($file->security_hash, $hash)) {

        if (!(isset($_GET['modal']) && $_GET['modal'] === 'true')) {
            header('Content-type: '.$file->type);
            header('X-Content-Type-Options: nosniff');

            // Only images are shown inline; anything else (HTML, SVG, PDF...) is always a download
            if (!isset($Params['user_parameters_unordered']['inline']) || $Params['user_parameters_unordered']['inline'] != 'true' || !in_array($file->type, array('image/png','image/bmp','image/gif','image/jpeg','image/webp','image/heic'), true)) {
                $safeExtension = preg_replace('/[^a-zA-Z0-9]/', '', (string)$file->extension);
                header('Content-Disposition: attachment; filename="'.$file->id.'-'.$file->chat_id.'.'.$safeExtension.'"');
                header('Referrer-Policy: no-referrer');
            }
        }

		$response = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.download', array('chat_file' => $file));

        if (isset($_GET['modal']) && $_GET['modal'] === 'true') {

            $tpl = erLhcoreClassTemplate::getInstance('lhchat/zoomimage.tpl.php');
            $tpl->set('fileImage', $file);
            echo $tpl->fetch();
            exit;

        } else {
            header('Content-length: ' . $file->size);

            // There was no callbacks or file not found etc, we try to download from standard location
            if ($response === false) {
                echo file_get_contents($file->file_path_server);
            } else {
                echo $response['filedata'];
            }
        }
	}

} catch (Exception $e) {
	header('Location: /');
	exit;
}
exit;

?>