<?php

use PHPUnit\Framework\TestCase;

/**
 * Pure helpers added while porting upstream security fixes (see SECURITY-UPSTREAM-SYNC.md).
 */
class SecurityHelpersTest extends TestCase
{
    public function testStripHtmlBBCodeRemovesBlocksAndStrayTags()
    {
        $this->assertSame('hello ', erLhcoreClassChatValidator::stripHtmlBBCode('hello [html]<b>x</b>[/html]'));
        $this->assertSame('a', erLhcoreClassChatValidator::stripHtmlBBCode('a[HTML_snippet]1[/html_snippet]'));
        $this->assertSame('plain text', erLhcoreClassChatValidator::stripHtmlBBCode('plain text'));
    }

    public function testStripHtmlBBCodeCannotBeReassembledFromNestedTags()
    {
        foreach (array(
            '[ht[html][/html]ml]<img src=x onerror=alert(1)>[/ht[html][/html]ml]',
            '[html][html]<script>alert(1)</script>[/html][/html]',
            '[[html]html][/html]<svg onload=alert(1)>[/html]',
        ) as $payload) {
            $clean = erLhcoreClassChatValidator::stripHtmlBBCode($payload);
            $this->assertFalse(erLhcoreClassChatValidator::hasHtmlBBCode($clean), $payload . ' => ' . $clean);
        }
    }

    public function testHasHtmlBBCode()
    {
        $this->assertTrue(erLhcoreClassChatValidator::hasHtmlBBCode('x [HTML]y[/HTML]'));
        $this->assertTrue(erLhcoreClassChatValidator::hasHtmlBBCode('[html_snippet]3[/html_snippet]'));
        $this->assertTrue(erLhcoreClassChatValidator::hasHtmlBBCode('only a closing [/html] tag'));
        $this->assertFalse(erLhcoreClassChatValidator::hasHtmlBBCode('we talk about html here'));
        $this->assertFalse(erLhcoreClassChatValidator::hasHtmlBBCode(null));
    }

    public function testCspDefaultsApplyToPermissionViewsOnly()
    {
        $csp = erLhcoreClassModule::buildContentSecurityPolicy(false, true, array(), '/index.php/audit/logjserror');
        $this->assertStringStartsWith("frame-ancestors 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'", $csp['enforce']);
        $this->assertStringContainsString("object-src 'none'", $csp['enforce']);
        $this->assertStringContainsString("form-action 'self'", $csp['enforce']);
        $this->assertStringEndsWith('report-uri /index.php/audit/logjserror', $csp['enforce']);
        $this->assertSame('', $csp['report_only']);

        $public = erLhcoreClassModule::buildContentSecurityPolicy(false, false);
        $this->assertSame("frame-ancestors 'self'", $public['enforce']);
    }

    public function testCspSettingsReportOnlyDisableAndModuleAdditions()
    {
        $reportOnly = erLhcoreClassModule::buildContentSecurityPolicy(array('report_only' => true, 'log_violations' => false), true, array('connect_src' => 'wss:'));
        $this->assertSame("frame-ancestors 'self'", $reportOnly['enforce']);
        $this->assertStringContainsString("connect-src 'self' https://maps.googleapis.com wss:", $reportOnly['report_only']);
        $this->assertStringNotContainsString('report-uri', $reportOnly['report_only']);

        $disabled = erLhcoreClassModule::buildContentSecurityPolicy(array('enabled' => false), true);
        $this->assertSame("frame-ancestors 'self'", $disabled['enforce']);

        // A directive cannot be smuggled in through a setting value, and an empty value drops it
        $custom = erLhcoreClassModule::buildContentSecurityPolicy(array('script_src' => "'self'; script-src *", 'form_action' => ''), true);
        $this->assertStringContainsString("script-src 'self' script-src *", $custom['enforce']);
        $this->assertSame(1, substr_count($custom['enforce'], 'script-src \'self\''));
        $this->assertStringNotContainsString('form-action', $custom['enforce']);
    }

    public function testCrossSiteRequestDetection()
    {
        $host = array('HTTP_HOST' => 'chat.example.com');

        // Fetch Metadata
        $this->assertFalse(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_SEC_FETCH_SITE' => 'same-origin')));
        $this->assertFalse(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_SEC_FETCH_SITE' => 'none')), 'URL opened by the operator');
        $this->assertTrue(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_SEC_FETCH_SITE' => 'cross-site')));
        $this->assertTrue(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_SEC_FETCH_SITE' => 'same-site')), 'a sibling subdomain is another origin');

        // Older browsers: Origin, then Referer
        $this->assertFalse(erLhcoreClassUserUtils::isCrossSiteRequest(array('HTTP_HOST' => 'chat.example.com:8443', 'HTTP_ORIGIN' => 'https://chat.example.com:8443')));
        $this->assertTrue(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_ORIGIN' => 'https://evil.example')));
        $this->assertTrue(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_ORIGIN' => 'null')));
        $this->assertFalse(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_REFERER' => 'https://chat.example.com/site_admin/')));
        $this->assertTrue(erLhcoreClassUserUtils::isCrossSiteRequest($host + array('HTTP_REFERER' => 'https://chat.example.com.evil.example/')));

        // API clients and curl send none of these
        $this->assertFalse(erLhcoreClassUserUtils::isCrossSiteRequest($host));
    }
}
