<?php
declare(strict_types=1);
namespace ProductionPortal;

use PDO;
use DomainException;

function initializeSamlConsent(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_confirmations (
        client_id TEXT NOT NULL, user_id INTEGER NOT NULL, fields TEXT NOT NULL,
        PRIMARY KEY(client_id,user_id)
    )');
}

/** Field names only: values and their order never invalidate a remembered confirmation. */
function samlConsentFields(array $data): array
{
    $fields=array_merge(['NameID','portal_api_code'],array_keys($data['attributes']));
    sort($fields,SORT_STRING);
    return $fields;
}

function samlConsentRemembered(PDO $db,string $client,int $user,array $fields): bool
{
    initializeSamlConsent($db);
    $stmt=$db->prepare('SELECT fields FROM portal_saml_confirmations WHERE client_id=? AND user_id=?');
    $stmt->execute([$client,$user]);$stored=$stmt->fetchColumn();$stmt->closeCursor();
    return is_string($stored) && json_decode($stored,true)===$fields;
}

function rememberSamlConsent(PDO $db,string $client,int $user,array $fields): void
{
    initializeSamlConsent($db);
    $db->prepare('INSERT INTO portal_saml_confirmations(client_id,user_id,fields) VALUES(?,?,?)
        ON CONFLICT(client_id,user_id) DO UPDATE SET fields=excluded.fields')
        ->execute([$client,$user,json_encode($fields,JSON_THROW_ON_ERROR)]);
}

/** Called after session authentication and, for decisions, the controller's CSRF check. */
function samlContinue(PDO $db,string $issuer,string $handle,array $request,int $user,array $design,bool $hasLogo,?array $input=null): never
{
    $decision=$input['decision']??null;
    if($input!==null && !in_array($decision,['once','remember','cancel'],true))throw new DomainException('Bitte wähle eine gültige Bestätigung.',400);
    if($decision==='cancel'){
        unset($_SESSION['saml_requests'][$handle]);
        header('Location: index.php',true,303);exit;
    }
    $data=samlLoginData($db,$request,$user);
    $fields=samlConsentFields($data);
    $approved=false;$changed=false;
    if($input!==null){
        $shown=$request['consent']??null;
        if(!is_array($shown)||($shown['user']??null)!==$user)throw new DomainException('Bitte starte die Bestätigung erneut.',403);
        $approved=($shown['fields']??null)===$fields;
        $changed=!$approved;
    }else{
        $approved=samlConsentRemembered($db,$request['client'],$user,$fields);
    }
    if($approved){
        // Recheck the live grant and the field set again during assertion issuance.
        $xml=samlResponse($db,$issuer,$request,$user,$fields);
        if($decision==='remember')rememberSamlConsent($db,$request['client'],$user,$fields);
        unset($_SESSION['saml_requests'][$handle]);
        samlPost($request['acs'],$xml,$request['relay'],$design,$hasLogo,$data['service']);
    }
    if(!empty($request['passive'])){
        unset($_SESSION['saml_requests'][$handle]);
        throw new DomainException('Für diesen Dienst ist eine interaktive Datenbestätigung erforderlich.',403);
    }
    $_SESSION['saml_requests'][$handle]['consent']=['user'=>$user,'fields'=>$fields];
    $nonce=base64_encode(random_bytes(24));
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'nonce-$nonce'; img-src 'self' data:; font-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    header('Cache-Control: no-store');header('Content-Type: text/html; charset=utf-8');
    require_once __DIR__.'/saml-view.php';
    echo portalTransferPage('',null,'',$nonce,$design,$hasLogo,$data['service'],['consent'=>[
        'attributes'=>$data['attributes'],'subject'=>(string)$user,'handle'=>$handle,
        'csrf'=>$_SESSION['csrf'],'changed'=>$changed
    ]]);
    exit;
}
