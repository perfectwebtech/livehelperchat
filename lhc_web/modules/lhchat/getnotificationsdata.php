<?php
header ( 'content-type: application/json; charset=utf-8' );
$itemsID = array();
$itemsTypes = array();
$notificationsTypes = array();

$type = 'pending_chat';
$notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Pending Chat');

$requestedIds = isset($Params['user_parameters_unordered']['id']) && is_array($Params['user_parameters_unordered']['id']) ? $Params['user_parameters_unordered']['id'] : array();

foreach ($requestedIds as $itemNotification) {
    $partsAlerts = explode('__',$itemNotification);
    $item = array_shift($partsAlerts);

    if (is_numeric($item)) {
        if (!in_array($item, $itemsID)) {
            $itemsID[] = $item;
            $itemsTypes[$item] = $type;
            $notificationsTypes[$item] = $partsAlerts;
        }
    } else {
        $type = $item;
    }    
}

if (empty($itemsID)) {
    echo json_encode(array());
    exit;
}

$items = erLhcoreClassChat::getList(array(
    'ignore_fields' => erLhcoreClassChat::$chatListIgnoreField,
    'filterin' => array(
        'id' => $itemsID
    )
));

$returnArray = array();

// A transferred chat may be outside the operator's departments; it is shown only when
// the pending transfer is addressed to this operator or to one of their departments.
$transferAllowedChatIds = array();
$transferChatIds = array();
foreach ($items as $item) {
    if (in_array($itemsTypes[$item->id], array('transfer_chat', 'transfer_chat_dep'))) {
        $transferChatIds[] = (int)$item->id;
    }
}

if (!empty($transferChatIds)) {
    $db = ezcDbInstance::get();
    $stmt = $db->prepare("SELECT * FROM lh_transfer WHERE chat_id IN (" . implode(',', $transferChatIds) . ")");
    $stmt->setFetchMode(PDO::FETCH_ASSOC);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $userData = $currentUser->getUserData(true);
    $userDepartaments = ($userData->all_departments == 0) ? erLhcoreClassUserDep::getUserDepartaments($currentUser->getUserID(), $userData->cache_version) : array();

    foreach ($rows as $row) {
        if ((int)$row['transfer_to_user_id'] > 0 && (int)$row['transfer_to_user_id'] == (int)$currentUser->getUserID()) {
            $transferAllowedChatIds[] = (int)$row['chat_id'];
        } elseif ((int)$row['dep_id'] > 0 && (int)$row['transfer_user_id'] != (int)$currentUser->getUserID() && ($userData->all_departments != 0 || in_array((int)$row['dep_id'], $userDepartaments))) {
            $transferAllowedChatIds[] = (int)$row['chat_id'];
        }
    }
}

foreach ($items as $item) {

    if (!erLhcoreClassChat::hasAccessToRead($item) && !in_array((int)$item->id, $transferAllowedChatIds)) {
        continue;
    }

    $nick = $item->nick;
    $department = (string)$item->department;
    $messageNotification = '';
    $forceShow = false;

    if ($itemsTypes[$item->id] == 'unread_chat') {
        $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Unread message');
    } elseif ($itemsTypes[$item->id] == 'active_chats') {
        $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Alert notification');

        $alertText = [];
        foreach ($notificationsTypes[$item->id] as $identifier) {
            $alert = erLhAbstractModelChatAlertIcon::findOne(array('filter' => array('identifier' => $identifier)));
            if ($alert instanceof erLhAbstractModelChatAlertIcon) {
                $alertText[] = $alert->name;
            }
        }

        $messageNotification = implode($alertText,"\n");

        $forceShow = true;
    } elseif ($itemsTypes[$item->id] == 'pending_chat') {
        $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Pending Chat');
    } elseif ($itemsTypes[$item->id] == 'bot_chats') {
        $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Bot Chat');
    } elseif ($itemsTypes[$item->id] == 'transfer_chat' || ($itemsTypes[$item->id] == 'transfer_chat_dep')) {
        
        if ($item->status == erLhcoreClassModelChat::STATUS_OPERATORS_CHAT) {
            $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','New message from operator');
            $nick = '';
            $department = '';
        } else {
            $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Transfer Chat');
        }
        
    } elseif ($itemsTypes[$item->id] == 'subject_chats') {
        $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Trigger alert chat!');
    } elseif ($itemsTypes[$item->id] == 'active_chat') {
        $notification_message_type = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Assigned Chat');
    }
    
    $type = $itemsTypes[$item->id];
    
    if ($type == 'active_chat' || $type == 'bot_chats') {
        $type = 'pending_chat';
    } elseif ($type == 'transfer_chat_dep') {
        $type = 'transfer_chat';
    }

    $titleParts = array_filter(array($notification_message_type, $nick, $department));

    // do not show notification if i'm not chat owner and it's already belongs to other user
    if ($forceShow == false && $item->user_id > 0 && $type != 'transfer_chat' && $item->user_id != $currentUser->getUserID()) {
        continue;
    }

    if ($messageNotification == ''){
        $messageNotification = erLhcoreClassChat::getGetLastChatMessagePending($item->id);
    }

    $returnArray[] = array(
        'nick' => implode(' | ', $titleParts),
        'msg' => $messageNotification,
        'nt' => $item->nick,
        'last_id_identifier' => $type,
        'last_id' => $item->id
    );
}

echo erLhcoreClassChat::safe_json_encode($returnArray);

exit();
?>