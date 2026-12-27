<?php
/**
 * Test fixture for the access checks of the smoke test: a pending chat of a tracked visitor, a chat
 * variable that changes the nick, and an operator without administrator permissions with an API key.
 *   php .github/scripts/access-fixture.php <lhc_web dir>   prints JSON
 */
chdir($argv[1]);
$_SERVER['REQUEST_URI'] = '/';
require_once 'ezcomponents/Base/src/base.php';
ezcBase::addClassRepository('./', './lib/autoloads');
spl_autoload_register(array('ezcBase', 'autoload'), true, false);
spl_autoload_register(array('erLhcoreClassSystem', 'autoload'), true, false);
erLhcoreClassSystem::init();
ezcBaseInit::setCallback('ezcInitDatabaseInstance', 'erLhcoreClassLazyDatabaseConfiguration');

$chat = new erLhcoreClassModelChat();
$chat->nick = 'Original Nick';
$chat->time = time();
$chat->status = erLhcoreClassModelChat::STATUS_PENDING_CHAT;
$chat->dep_id = 1;
$chat->hash = erLhcoreClassChat::generateHash();
$chat->saveThis();

$online = new erLhcoreClassModelChatOnlineUser();
$online->vid = 'smokevid' . bin2hex(random_bytes(8));
$online->ip = '127.0.0.1';
$online->chat_id = $chat->id;
$online->dep_id = 1;
$online->last_visit = time();
$online->first_visit = time();
$online->saveThis();

$chat->online_user_id = $online->id;
$chat->saveThis();

$variable = new erLhAbstractModelChatVariable();
$variable->dep_id = 0;
$variable->js_variable = 'lhc_var.smoke_nick';
$variable->var_name = 'Smoke nick';
$variable->var_identifier = 'lhc.nick';
$variable->type = 0;
$variable->saveThis();

$group = erLhcoreClassModelGroup::findOne(array('filter' => array('name' => 'Operators')));

$user = new erLhcoreClassModelUser();
$user->username = 'plain.operator';
$user->email = 'plain.operator@example.com';
$user->name = 'Plain';
$user->surname = 'Operator';
$user->setPassword('PlainOperator!123');
$user->saveThis();
$user->user_groups_id = array($group->id);
$user->setUserGroups();

$key = new erLhAbstractModelRestAPIKey();
$key->api_key = 'plainkey00000000000000000000000000000000';
$key->user_id = $user->id;
$key->active = 1;
$key->saveThis();

echo json_encode(array('id' => (int)$chat->id, 'hash' => $chat->hash, 'vid' => $online->vid, 'user' => (int)$user->id, 'group' => (int)$group->id));
