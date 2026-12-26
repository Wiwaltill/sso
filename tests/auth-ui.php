<?php
declare(strict_types=1);
require $argv[1]??__DIR__.'/../src/auth-ui.php';
require __DIR__.'/../src/local.php';
require __DIR__.'/../src/auth.php';
require __DIR__.'/../src/settings.php';
require __DIR__.'/../src/saml-view.php';
use PortalSuiteUi\AuthUi;
function verify(bool $ok):void{if(!$ok)throw new RuntimeException('Authentication UI regression');}
verify(AuthUi::logoutUrl('https://portal.example.org/sub/index.php?tenant=example&page=old')==='https://portal.example.org/sub/index.php?tenant=example&page=logout');
foreach(['http://portal.example.org/','//portal.example.org/','https://user@portal.example.org/','https://portal.example.org/#test',"https://portal.example.org/\r\nX: bad"] as $bad){try{AuthUi::logoutUrl($bad);throw new LogicException('Unsafe issuer accepted');}catch(InvalidArgumentException){}}
ob_start();AuthUi::logoutPanel('/login?one=1&two=2','https://portal.example.org/index.php?tenant=example');$panel=ob_get_clean();
verify(str_contains($panel,'Erneut anmelden')&&str_contains($panel,'Überall abmelden')&&str_contains($panel,'tenant=example&amp;page=logout')&&!str_contains($panel,'<form'));
ob_start();AuthUi::logoutPanel('/login');$local=ob_get_clean();verify(!str_contains($local,'data-logout-everywhere'));
$_SERVER['SCRIPT_NAME']='/portal/index.php';
$xml='<test>synthetic</test>';$relay='a&b';
$html=ProductionPortal\samlPostPage('https://app.example.org/portal-login',$xml,$relay,'sample-nonce',['primary_color'=>'#f7941d','header_color'=>'#213c4a','theme'=>'dark','company_name'=>'Example <script>bad</script>'],false,'Tool <script>bad</script>');
$doc=new DOMDocument();@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
verify($xpath->query('//button[@type="submit"]')->length===1);
verify($xpath->query('//input[@name="SAMLResponse"]')->item(0)->getAttribute('value')===base64_encode($xml));
verify($xpath->query('//input[@name="RelayState"]')->item(0)->getAttribute('value')===$relay);
verify(!str_contains($html,'<script>bad</script>')&&str_contains($html,'/portal/service-transfer.js'));
verify(str_contains($html,'bi-box-arrow-in-right')&&str_contains($html,'Anmeldung im Produktionsportal war erfolgreich.')&&str_contains($html,'Zum Dienst'));
verify($xpath->query('//a[@id="portal-transfer-cancel" and @href="/portal/index.php"]')->length===1);
verify(str_contains($html,'/portal/theme.js')&&str_contains($html,'data-bs-theme="dark"')&&str_contains($html,'data-suite-footer'));
echo "PASS branded handoff, visible manual POST, escaping, payload preservation and shared logout actions\n";

$launch=ProductionPortal\serviceLaunchPage('https://app.example.org/admin?view=team&sort=name','sample-nonce',['theme'=>'dark','company_name'=>'Example'],false,'Tool <script>bad</script>');
verify(str_contains($launch,'Dienst wird geöffnet')&&str_contains($launch,'id="portal-service-continue"')&&str_contains($launch,'service-transfer.js')&&!str_contains($launch,'war erfolgreich'));
verify(str_contains($launch,'/admin?view=team&amp;sort=name')&&!str_contains($launch,'SAMLResponse')&&!str_contains($launch,'<script>bad</script>'));
verify(ProductionPortal\loginReturnTarget('index.php?launch=client%3Aexample&url=https%3A%2F%2Fother.example.org')==='index.php?launch=client%3Aexample');
verify(ProductionPortal\loginReturnTarget('index.php?launch[]=client:example')==='index.php');
echo "PASS authorized launch presentation, exact target, escaping and safe login return\n";

foreach([[403,false,'Zugriff verweigert'],[400,true,'Anmeldung abgelaufen'],[503,false,'Anmeldung nicht möglich']] as [$status,$expired,$heading]){
    $failure=ProductionPortal\samlErrorPage('Example <script>bad</script>',$status,'nonce',['company_name'=>'Example','theme'=>'dark'],false,$expired);
    $doc=new DOMDocument();@$doc->loadHTML($failure);$xpath=new DOMXPath($doc);
    verify($xpath->evaluate('string(//h1)')===$heading);
    verify($xpath->query('//a[@data-service-error-home and @href="/portal/index.php"]')->length===1);
    verify($xpath->query('//form|//input')->length===0);
    verify(!str_contains($failure,'<script>bad</script>')&&!str_contains($failure,'service-transfer.js')&&!str_contains($failure,'SAMLResponse'));
    verify(str_contains($failure,'data-bs-theme="dark"')&&str_contains($failure,'data-suite-footer')&&str_contains($failure,'noindex,nofollow'));
}
echo "PASS branded failure pages, safe overview navigation, escaping and no SAML transport\n";

$login=ProductionPortal\portalLoginPage('nonce',['theme'=>'dark'],false,[
    'csrf'=>str_repeat('a',64),'return_to'=>'index.php?page=profile#password',
    'username'=>'sample <script>bad</script>','remember'=>true,
    'error'=>'Example <script>bad</script>','notice'=>null,'warning'=>false
]);
$doc=new DOMDocument();@$doc->loadHTML($login);$xpath=new DOMXPath($doc);
verify($xpath->query('//input[@name="return_to"]')->item(0)->getAttribute('value')==='index.php?page=profile#password');
verify(!$xpath->query('//input[@name="password"]')->item(0)->hasAttribute('value'));
verify($xpath->query('//input[@name="remember" and @checked]')->length===1);
verify(!str_contains($login,'<script>bad</script>')&&!str_contains($login,'service-transfer.js')&&!str_contains($login,'SAMLResponse'));
verify(str_contains($login,'password-visibility.js')&&str_contains($login,'async-forms.js')&&str_contains($login,'login-return.js'));
echo "PASS login password is not reflected, identity escaping, remembered choice and local destination\n";
