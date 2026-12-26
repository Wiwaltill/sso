<?php
declare(strict_types=1);
// Exercise the real public entry point with an isolated database and an SMTP test double.
// This must not preload settings.php: missing entry-point dependencies caused a silent delivery failure.
$root = sys_get_temp_dir().'/portal-password-test-'.bin2hex(random_bytes(6));
mkdir($root.'/public',0700,true);
mkdir($root.'/src/vendor/phpmailer',0700,true);
mkdir($root.'/src/portal-updater',0700,true);
foreach (['maintenance.php','footer.php','brand.php'] as $name) copy(__DIR__.'/../src/portal-updater/'.$name,$root.'/src/portal-updater/'.$name);
register_shutdown_function(static function () use ($root): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $path) {
        $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    }
    rmdir($root);
});
foreach (['local.php','auth.php','email.php','email-template.php','settings.php','saml-view.php'] as $name) copy(__DIR__.'/../src/'.$name,$root.'/src/'.$name);
foreach (['password.php','toast.js','async-forms.js','portal.css'] as $name) copy(__DIR__.'/../public/'.$name,$root.'/public/'.$name);
file_put_contents($root.'/config.local.php',"<?php return ['portal_url'=>'https://portal.example.org/index.php'];");
define('PORTAL_TEST_CAPTURE',$root.'/capture.json');
file_put_contents($root.'/src/vendor/phpmailer/Exception.php',"<?php\n");
file_put_contents($root.'/src/vendor/phpmailer/SMTP.php',"<?php\n");
file_put_contents($root.'/src/vendor/phpmailer/PHPMailer.php', <<<'STUB'
<?php
namespace PHPMailer\PHPMailer;
#[\AllowDynamicProperties]
class PHPMailer {
    public function __construct(bool $exceptions) {}
    public function isSMTP(): void {}
    public function isHTML(bool $html): void {}
    public function setFrom(string $email,string $name): void {}
    public function addAddress(string $email): void { $this->recipient=$email; }
    public function send(): bool {
        file_put_contents(PORTAL_TEST_CAPTURE,json_encode(['to'=>$this->recipient,'html'=>$this->Body,'text'=>$this->AltBody]));
        return true;
    }
}
STUB);
$db = new PDO('sqlite:'.$root.'/portal.sqlite');
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, active INTEGER, password TEXT)');
$db->exec("INSERT INTO users VALUES (7,'test-user',1,'test-password-hash')");
$db->exec('CREATE TABLE portal_account_emails (user_id INTEGER PRIMARY KEY,email TEXT COLLATE NOCASE UNIQUE)');
$db->exec("INSERT INTO portal_account_emails VALUES (7,'test@example.org')");
$db->exec('CREATE TABLE portal_mail_settings (id INTEGER PRIMARY KEY, settings TEXT)');
$db->prepare('INSERT INTO portal_mail_settings VALUES (1,?)')->execute([json_encode(['host'=>'smtp.example.org','port'=>587,'security'=>'tls','username'=>'test','password'=>'test-secret','from'=>'portal@example.org','name'=>'Portal'])]);
$_SERVER['HTTPS']='on'; $_SERVER['REQUEST_METHOD']='POST'; $_SERVER['REMOTE_ADDR']='127.0.0.1';
$_GET=[]; $_COOKIE=[];
ob_start();
session_save_path($root);
session_name('production_portal');
session_start(['use_strict_mode'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax']);
$_SESSION['csrf']=str_repeat('c',64);
session_write_close();
$_POST=['action'=>'request','csrf'=>str_repeat('c',64),'email'=>'test@example.org'];
require $root.'/public/password.php';
$html=ob_get_clean();
if (!is_file(PORTAL_TEST_CAPTURE)) throw new RuntimeException('Password recovery never reached mail delivery.');
$message=json_decode(file_get_contents(PORTAL_TEST_CAPTURE),true,flags:JSON_THROW_ON_ERROR);
if ($message['to']!=='test@example.org' || !str_contains($message['html'],'Neues Passwort festlegen') || !str_contains($message['text'],'token=')) throw new RuntimeException('Missing recipient or reset content.');
if ((int)$db->query('SELECT COUNT(*) FROM portal_password_links WHERE user_id=7')->fetchColumn()!==1) throw new RuntimeException('Reset link was not retained after delivery.');
if (!str_contains($html,'erhältst du eine E-Mail')) throw new RuntimeException('Missing recovery confirmation.');
session_write_close();
echo "Password recovery entry-point regression passed (no real email sent).\n";
