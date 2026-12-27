<?php
header ( 'content-type: application/json; charset=utf-8' );
header ( 'Access-Control-Allow-Origin: *' );
header ( 'Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept' );

$vid = false;
$chatID = null;
$hash = '';

// Variables of a chat are changed only with the chat hash. The visitor id alone is not a permission for that.

if ($Params ['user_parameters_unordered'] ['hash'] != '') {
    list ( $chatID, $hash ) = array_pad ( explode ( '_', (string)$Params ['user_parameters_unordered'] ['hash'], 2 ), 2, '' );
} else if ($Params ['user_parameters_unordered'] ['hash_resume'] != '') {
    list ( $chatID, $hash ) = array_pad ( explode ( '_', (string)$Params ['user_parameters_unordered'] ['hash_resume'], 2 ), 2, '' );
}

if ($Params ['user_parameters_unordered'] ['vid'] != '') {
    $vid = erLhcoreClassModelChatOnlineUser::fetchByVid($Params ['user_parameters_unordered'] ['vid']);
}

try {

    if (is_numeric($chatID) && $chatID > 0) {
        $chat = erLhcoreClassChat::getSession ()->load ( 'erLhcoreClassModelChat', $chatID );
    } else {
        $chat = false;
    }

    if (is_object($vid)) {

        $data = $_POST ['data'];
        $jsonData = json_decode ( $data, true );
        erLhcoreClassChatValidator::validateJSVarsVisitor ( $vid, $jsonData);

        if (
            is_object($chat) && erLhcoreClassChat::safeHashEquals($chat->hash, $hash) &&
            ($chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_PENDING_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_ACTIVE_CHAT) &&
            (!in_array($chat->status_sub, array(erLhcoreClassModelChat::STATUS_SUB_SURVEY_COMPLETED, erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT, erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW, erLhcoreClassModelChat::STATUS_SUB_CONTACT_FORM)))
        ) {

            // Update chat variables
            erLhcoreClassChatValidator::validateJSVarsChat ($chat, $jsonData);

            // Force operators to check for new messages
            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.data_changed_chat', array(
                'chat' => & $chat
            ));
        }

        echo json_encode(array('stored' => 'true'));
        exit;
    } else {
        echo json_encode(array('stored' => 'false'));
        exit;
    }

} catch ( Exception $e ) {

}
exit ();

?>