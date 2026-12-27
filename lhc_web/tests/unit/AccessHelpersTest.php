<?php

use PHPUnit\Framework\TestCase;

/**
 * Checks of values a visitor, a webhook or an API client controls.
 */
class AccessHelpersTest extends TestCase
{
    public function testSafeHashEqualsIsTypeSafe()
    {
        $this->assertTrue(erLhcoreClassChat::safeHashEquals('abc123', 'abc123'));
        $this->assertFalse(erLhcoreClassChat::safeHashEquals('abc123', 'abc124'));
        // JSON true loosely equals any non empty string
        $this->assertFalse(erLhcoreClassChat::safeHashEquals('abc123', true));
        $this->assertFalse(erLhcoreClassChat::safeHashEquals('0e12', '0e34'));
        $this->assertFalse(erLhcoreClassChat::safeHashEquals('abc123', array('abc123')));
        $this->assertFalse(erLhcoreClassChat::safeHashEquals('abc123', null));
        // a record without a hash is never open to an empty one
        $this->assertFalse(erLhcoreClassChat::safeHashEquals('', ''));
        $this->assertFalse(erLhcoreClassChat::safeHashEquals(null, ''));
    }

    public function testVisitorId()
    {
        $this->assertTrue(erLhcoreClassModelChatOnlineUser::isValidVid('a1B2-c3_d4.e5'));
        foreach (array('', "abc\n", '<b>', str_repeat('a', 51), array('a'), true, null) as $vid) {
            $this->assertFalse(erLhcoreClassModelChatOnlineUser::isValidVid($vid));
        }
    }

    public function testOnlyOfferedInvitationsAreShown()
    {
        $visitor = new erLhcoreClassModelChatOnlineUser();
        $visitor->online_attr_system_array = array();
        $visitor->invitation_id = 3;

        $this->assertTrue($visitor->canShowInvitation(3), 'assigned by the server');
        $this->assertFalse($visitor->canShowInvitation(7));
        $this->assertTrue($visitor->rememberOfferedInvitations(array(7, 8)));
        $this->assertFalse($visitor->rememberOfferedInvitations(array(8)), 'nothing new to save');
        $this->assertTrue($visitor->canShowInvitation('7'));
        foreach (array(9, true, '7 OR 1=1', array(7), 0, -7, null) as $id) {
            $this->assertFalse($visitor->canShowInvitation($id));
        }
        $visitor->rememberOfferedInvitations(range(100, 300));
        $this->assertFalse($visitor->canShowInvitation(7), 'the list does not grow without limit');
        $this->assertTrue($visitor->canShowInvitation(300));
    }

    public function testWebhookConditions()
    {
        $match = array('erLhcoreClassChatWebhookIncoming', 'conditionValueMatches');
        $this->assertTrue($match('message', 'message'));
        $this->assertTrue($match(5, '5'));
        $this->assertTrue($match('b', array('a', 'b')));
        $this->assertTrue($match(true, true));
        $this->assertTrue($match(0, false));
        $this->assertFalse($match(true, 'my-secret'), 'JSON true must not satisfy a secret');
        $this->assertFalse($match(true, array('a', 'b')));
        $this->assertFalse($match('1e3', '1000'));
        $this->assertFalse($match(null, false));
        $this->assertFalse($match(array('a'), 'a'));
    }

    public function testButtonClickValues()
    {
        $this->assertTrue(erLhcoreClassGenericBotWorkflow::isSameClickValue('12', 12));
        $this->assertFalse(erLhcoreClassGenericBotWorkflow::isSameClickValue('delete_order', true));
        $this->assertFalse(erLhcoreClassGenericBotWorkflow::isSameClickValue('0e1', '0'));
    }

    public function testMessageButtonStaysInsideItsUrl()
    {
        $html = erLhcoreClassBBCode::make_clickable('[button_action=../../user/delete/2]x[/button_action]', array('sender' => 0));
        $this->assertStringNotContainsString('/user', $html);
        $this->assertStringNotContainsString('../', $html);
    }

    public function testUploadNames()
    {
        $this->assertSame('photo 1.jpg', erLhcoreClassFileUpload::sanitizeUploadName('photo  1.jpg'));
        $this->assertSame('фото.png', erLhcoreClassFileUpload::sanitizeUploadName('фото.png'));
        $this->assertSame('a.png', erLhcoreClassFileUpload::sanitizeUploadName('&lt;img src=x onerror=alert(1)&gt;a.png'));
        $this->assertSame('file.htaccess', erLhcoreClassFileUpload::sanitizeUploadName('.htaccess'));
        $this->assertSame('file', erLhcoreClassFileUpload::sanitizeUploadName(''));
        $this->assertStringNotContainsString('/', erLhcoreClassFileUpload::sanitizeUploadName('../../etc/passwd'));
        $long = erLhcoreClassFileUpload::sanitizeUploadName(str_repeat('a', 400) . '.pdf');
        $this->assertSame(250, mb_strlen($long));
        $this->assertStringEndsWith('.pdf', $long);
    }

    public function testFormValuesAreNotAngularExpressions()
    {
        $html = erLhcoreClassFormRenderer::renderValueAttribute('{{constructor.constructor(1)}}"<[[input||name=x]]');
        $this->assertStringStartsWith('ng-non-bindable ', $html);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringNotContainsString('<', $html);
        // the browser shows what the visitor has typed
        $this->assertStringContainsString('value="' . '&#123;&#123;constructor', $html);

        // a field with its own directives is compiled, so the expression is broken instead
        $bound = html_entity_decode(erLhcoreClassFormRenderer::renderValueAttribute('{{{a}}', array('ng-model' => 'x')));
        $this->assertStringNotContainsString('{{', $bound);

        // the form author may use expressions
        $this->assertSame('value="{{name}}"', erLhcoreClassFormRenderer::renderValueAttribute('{{name}}', array('value' => '{{name}}')));
        $this->assertSame('value="Ann"', erLhcoreClassFormRenderer::renderValueAttribute('Ann'));

        $this->assertStringNotContainsString('"><i>', erLhcoreClassFormRenderer::renderHiddenInput('jsvar["><i>]', 'x'));
    }

    public function testDefaultAutologinSecretIsRefused()
    {
        $this->assertFalse(erLhcoreClassUserUtils::isAutologinSecretValid('please_change_me'));
        $this->assertFalse(erLhcoreClassUserUtils::isAutologinSecretValid('short'));
        $this->assertFalse(erLhcoreClassUserUtils::isAutologinSecretValid(null));
        $this->assertTrue(erLhcoreClassUserUtils::isAutologinSecretValid('a-long-own-secret'));
    }

    public function testPushSubscriptionsGoOnlyToPushServices()
    {
        $sub = function ($endpoint) { return json_encode(array('endpoint' => $endpoint, 'keys' => array('p256dh' => 'x', 'auth' => 'y'))); };
        foreach (array('https://fcm.googleapis.com/fcm/send/abc:def', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/x', 'https://wns2-par02p.notify.windows.com/w/?token=x') as $ok) {
            $this->assertTrue(erLhcoreClassNotifications::isValidSubscription($sub($ok)), $ok);
        }
        foreach (array(
            'http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://db:3306/', 'https://fcm.googleapis.com:6379/x',
            'https://fcm.googleapis.com@10.0.0.1/', 'https://fcm.googleapis.com.evil.example/', 'https://evilpush.apple.com/',
            'https://10.0.0.1\\@fcm.googleapis.com/', "https://fcm.googleapis.com/\r\nX: y", 'file:///etc/passwd', array('x'), ''
        ) as $bad) {
            $this->assertFalse(erLhcoreClassNotifications::isValidSubscription($sub($bad)), json_encode($bad));
        }
        $this->assertFalse(erLhcoreClassNotifications::isValidSubscription('not json'));
        $this->assertFalse(erLhcoreClassNotifications::isValidSubscription(array('endpoint' => 'https://fcm.googleapis.com/x')));
        $this->assertTrue(erLhcoreClassNotifications::isValidSubscription($sub('https://push.example.org/x'), array('push.example.org')));
    }
}
