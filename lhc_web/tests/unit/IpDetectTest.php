<?php

use PHPUnit\Framework\TestCase;

class IpDetectTest extends TestCase
{
    private $server;
    private $proxyMode;
    private $trustedProxies;
    private $proxyHeader;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->proxyMode = erLhcoreClassSystem::$proxyMode;
        $this->trustedProxies = erLhcoreClassSystem::$trustedProxies;
        $this->proxyHeader = erLhcoreClassSystem::$proxyHeader;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        erLhcoreClassSystem::$proxyMode = $this->proxyMode;
        erLhcoreClassSystem::$trustedProxies = $this->trustedProxies;
        erLhcoreClassSystem::$proxyHeader = $this->proxyHeader;
    }

    private function request($remoteAddr, array $headers = array(), $proxyMode = true, array $trusted = array(), $header = 'HTTP_X_FORWARDED_FOR')
    {
        unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP']);
        $_SERVER['REMOTE_ADDR'] = $remoteAddr;
        foreach ($headers as $name => $value) {
            $_SERVER[$name] = $value;
        }
        erLhcoreClassSystem::$proxyMode = $proxyMode;
        erLhcoreClassSystem::$trustedProxies = $trusted;
        erLhcoreClassSystem::$proxyHeader = $header;
        return erLhcoreClassIPDetect::getIP();
    }

    public function testForwardedHeaderIgnoredWithoutProxyMode()
    {
        $this->assertSame('203.0.113.7', $this->request('203.0.113.7', array('HTTP_X_FORWARDED_FOR' => '1.2.3.4'), false));
    }

    public function testPublicPeerCannotSpoofWhenNoProxyListIsConfigured()
    {
        $this->assertSame('203.0.113.7', $this->request('203.0.113.7', array('HTTP_X_FORWARDED_FOR' => '1.2.3.4')));
        $this->assertSame('203.0.113.7', $this->request('203.0.113.7', array('HTTP_CF_CONNECTING_IP' => '1.2.3.4')));
    }

    public function testPrivateProxyIsTrustedByDefaultAndRightmostUntrustedHopWins()
    {
        // The client prepended a fake entry; the proxy appended the real peer address.
        $this->assertSame('198.51.100.9', $this->request('172.18.0.5', array('HTTP_X_FORWARDED_FOR' => '1.2.3.4, 198.51.100.9')));
        $this->assertSame('198.51.100.9', $this->request('127.0.0.1', array('HTTP_X_FORWARDED_FOR' => '198.51.100.9, 10.0.0.2')));
        // a client on a private network behind the proxy (all hops trusted): the client, not the proxy
        $this->assertSame('172.18.0.1', $this->request('172.18.0.5', array('HTTP_X_FORWARDED_FOR' => '172.18.0.1')));
        // an invalid entry stops the walk; entries left of it are not trusted
        $this->assertSame('172.18.0.5', $this->request('172.18.0.5', array('HTTP_X_FORWARDED_FOR' => '1.2.3.4, garbage')));
    }

    public function testConfiguredProxyListIsExclusive()
    {
        $this->assertSame('172.18.0.5', $this->request('172.18.0.5', array('HTTP_X_FORWARDED_FOR' => '198.51.100.9'), true, array('192.0.2.0/24')));
        $this->assertSame('198.51.100.9', $this->request('192.0.2.10', array('HTTP_X_FORWARDED_FOR' => '198.51.100.9'), true, array('192.0.2.0/24')));
    }

    public function testCustomHeaderMustHoldASingleIp()
    {
        $this->assertSame('198.51.100.9', $this->request('10.0.0.1', array('HTTP_CF_CONNECTING_IP' => '198.51.100.9'), true, array(), 'HTTP_CF_CONNECTING_IP'));
        $this->assertSame('10.0.0.1', $this->request('10.0.0.1', array('HTTP_CF_CONNECTING_IP' => '<script>'), true, array(), 'HTTP_CF_CONNECTING_IP'));
    }

    public function testIpInRange()
    {
        $this->assertTrue(erLhcoreClassIPDetect::ip_in_range('10.1.2.3', '10.0.0.0/8'));
        $this->assertTrue(erLhcoreClassIPDetect::ip_in_range('10.1.2.3', '10.1.2.*'));
        $this->assertTrue(erLhcoreClassIPDetect::ip_in_range('10.1.2.3', '10.1.2.0-10.1.2.10'));
        $this->assertTrue(erLhcoreClassIPDetect::ip_in_range('10.1.2.3', '10.1.0.0/255.255.0.0'));
        $this->assertTrue(erLhcoreClassIPDetect::ip_in_range('2001:db8::1', '2001:db8::/32'));
        $this->assertTrue(erLhcoreClassIPDetect::ip_in_range('::1', '0:0:0:0:0:0:0:1'));
        $this->assertFalse(erLhcoreClassIPDetect::ip_in_range('11.1.2.3', '10.0.0.0/8'));
        $this->assertFalse(erLhcoreClassIPDetect::ip_in_range('2001:db9::1', '2001:db8::/32'));
        $this->assertFalse(erLhcoreClassIPDetect::ip_in_range('10.1.2.3', '2001:db8::/32'));
        $this->assertFalse(erLhcoreClassIPDetect::ip_in_range('not-an-ip', '10.0.0.0/8'));
    }
}
