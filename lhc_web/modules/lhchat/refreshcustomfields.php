<?php 

header('content-type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept');

// Chat data is changed only with the chat hash. The visitor id alone is not a permission for that.
$chatHash = $Params['user_parameters_unordered']['hash'] != '' ? $Params['user_parameters_unordered']['hash'] : $Params['user_parameters_unordered']['hash_resume'];

if ($chatHash != '') {

    list($chatID, $hash) = array_pad(explode('_', (string)$chatHash, 2), 2, '');

    try {

        if (is_numeric($chatID) && $chatID > 0) {
            $chat = erLhcoreClassChat::getSession()->load( 'erLhcoreClassModelChat', $chatID);
        } else {
            $chat = false;
        }

        if ($chat instanceof erLhcoreClassModelChat && erLhcoreClassChat::safeHashEquals($chat->hash, $hash) && ($chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_PENDING_CHAT || $chat->status == erLhcoreClassModelChat::STATUS_ACTIVE_CHAT)) {
            
            if ($chat instanceof erLhcoreClassModelChat)
            {
                erLhcoreClassChatValidator::validateCustomFieldsRefresh($chat);      
                
                $chat->user_typing = time();
                $chat->user_typing_txt = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/refreshcustomfields','Data refreshed');
                $chat->operation_admin .= "lhinst.updateVoteStatus(".$chat->id.");";
                $chat->saveThis(array('ignore' => array('status')));
                
                // Force operators to check for new messages
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.data_changed_chat', array(
                    'chat' => & $chat
                ));
            }
            echo json_encode(array('stored' => 'true'));
            exit;
        }
    } catch (Exception $e) {
        // Do nothing
    }
}

echo json_encode(array('stored' => 'false'));
exit;

?>