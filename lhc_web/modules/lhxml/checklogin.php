<?php

// Debug
//erLhcoreClassLog::write(print_r($_POST,true));

header('Content-type: application/json');

@ini_set('session.cookie_samesite', 'None');
@ini_set('session.cookie_secure', true);

$currentUser = erLhcoreClassUser::instance();

if (erLhcoreClassUserUtils::authenticateXmlApi(isset($_POST['username']) ? $_POST['username'] : '', isset($_POST['password']) ? $_POST['password'] : ''))
{     
        echo json_encode(
            array('result' => true)
        );
          
} else {

    echo json_encode(
            array('result' => false)
        );    
}
  

exit;
?>