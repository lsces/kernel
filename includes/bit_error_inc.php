<?php
/**
 * Custom ADODB Error Handler. This will be called with the following params
 *
 * @package kernel
 * @subpackage functions
 * @version V3.94  13 Oct 2003  (c) 2000-2003 John Lim (jlim@natsoft.com.my). All rights reserved.
 * Released under both BSD license and Lesser GPL library license.
 * Whenever there is any discrepancy between the two licenses,
 * the BSD license will take precedence.
 *
 * Set tabs to 4 for best viewing.
 *
 * Latest version is available at http://php.weblogs.com
 *
 */

/**
 * required setup
 */
namespace Bitweaver;

/**
 * set error handling
 */
if( !\defined( 'BIT_INSTALL' ) &&  !defined( 'ADODB_ERROR_HANDLER' )  ) {
	define( 'ADODB_ERROR_HANDLER', '\Bitweaver\bitdb_error_handler' );
}

/**
 * Switch debug level in database
 *
 **/
function bit_db_debug( $pLevel = 99 ) {
	global $gDebug, $gBitDb;
	$gDebug = $pLevel;
	if( \is_object( $gBitDb) ) {
		$gBitDb->debug( $pLevel );
	}
}

/**
 * Output in a pseudo standard output format
 *
 *    LogFormat "%V %h %l %{USERID}e %t \"%r\" %>s %b \"%{Referer}i\" \"%{User-agent}i\" \"%{Cookie}n\""  combinedcookie
 *
 **/
function bit_print_log( $pLogParams, $pLogMessages ) {
	global $gBitUser;
	$virtualHost = BitBase::getParameter( $pLogParams, 'hostname', $_SERVER['HTTP_HOST'] );
	$remoteAddr = BitBase::getParameter( $pLogParams, 'remote_addr', $_SERVER['REMOTE_ADDR'] );
	$userAgent = BitBase::getParameter( $pLogParams, 'user_agent', $_SERVER['HTTP_USER_AGENT'] );
	$statusCode = BitBase::getParameter( $pLogParams, 'status_code', 200 );
	$scriptFilename = BitBase::getParameter( $pLogParams, 'script_uri', $_SERVER['SCRIPT_FILENAME'] );
	$ident = BitBase::getParameter( $pLogParams, 'ident', '-' );
	$userName = BitBase::getParameter( $pLogParams, 'username', $gBitUser->getField('username') );
	$executionTime = BitBase::getParameter( $pLogParams, 'exectime', '-' );
	$logTimestamp = BitBase::getParameter( $pLogParams, 'timestamp', date( '[d/M/Y:H:i:s O]' ) );

	for( $i = 1; $i < func_num_args(); $i++ ) {
		if( $pLogMessage = func_get_arg( $i ) ) {
			$errlines = explode( "\n", \is_array( $pLogMessage ) || \is_object( $pLogMessage ) ? vc( $pLogMessage, false ) : $pLogMessage);
			foreach ($errlines as $txt) {
				print "$virtualHost $remoteAddr $ident $userName $logTimestamp \"$scriptFilename\" $statusCode $executionTime \"$userAgent\" $pLogMessage\n";
			}
		} else {
			print "$virtualHost $remoteAddr $ident $userName $logTimestamp \"$scriptFilename\" $statusCode $executionTime \"$userAgent\"\n";
		}
	}
}

function bit_error_log() {
	for( $i = 0; $i < func_num_args(); $i++ ) {
		if( $pLogMessage = func_get_arg( $i ) ) {
			$errlines = explode( "\n", \is_array( $pLogMessage ) || \is_object( $pLogMessage ) ? vc( $pLogMessage, false ) : $pLogMessage);
			foreach ($errlines as $txt) {
				error_log($txt);
			}
		}
	}
	error_log( 'SCRIPT_URI: '.BitBase::getParameter( $_SERVER, 'SCRIPT_URI', 'OUTPUT' )."\n".bit_stack( 5 ) );
}

function emergency_break(  ) {
	global $gBitSystem;
	if( \is_object( $gBitSystem ) ) {
		$gBitSystem->setHttpStatus( HttpStatusCodes::HTTP_BAD_REQUEST );
	}

	vd( 'EMERGENCY BREAK' );
	foreach (\func_get_args () as $arg){
		vd( $arg );
	}
	bt(); die;
}

if( !function_exists( 'eb' ) ) {
	function eb() {
		emergency_break( \func_get_args() );
	}
}

/**
 * Remember a secret (the database password) so that it never appears in an error report.
 */
function bit_error_secret( ?string $pSecret = null ): array {
	static $secrets = [];
	if( $pSecret !== null && \strlen( $pSecret ) >= 4 ) {
		$secrets[$pSecret] = true;
	}
	return \array_map( 'strval', \array_keys( $secrets ) );
}

/**
 * Replace any remembered secret in text bound for an email or log.
 */
function bit_error_mask_text( string $pText ): string {
	foreach( bit_error_secret() as $secret ) {
		$pText = \str_replace( [ $secret, \htmlspecialchars( $secret ) ], '********', $pText );
	}
	return $pText;
}

/**
 * Hide the values of keys that hold passwords, tokens or sessions. $pAll hides every value (cookies).
 */
function bit_error_mask_hash( array $pHash, bool $pAll = false ): array {
	foreach( $pHash as $key => $value ) {
		if( \is_array( $value ) ) {
			$pHash[$key] = bit_error_mask_hash( $value, $pAll );
		} elseif( $pAll || preg_match( '/pass|pwd|_pw$|secret|token|cookie|authoriz|api.?key|session|csrf/i', (string)$key ) ) {
			$pHash[$key] = '********';
		}
	}
	return $pHash;
}

/**
 * The text of an error email: the message, the request variables and the server variables, without secrets.
 */
function bit_error_email_body( $pMessage, $pGlobalVars = [] ) {
	$separator = "\n";
	$indent = "  ";
	$parameters = '';
	if( empty( $pGlobalVars ) ) {
		$pGlobalVars = [
			'$_POST'   => $_POST,
			'$_GET'    => $_GET,
			'$_FILES'  => $_FILES,
			'$_COOKIE' => $_COOKIE,
		];
	}
	foreach( $pGlobalVars as $global => $hash ) {
		if( !empty( $hash )) {
			$hash = \is_array( $hash ) ? bit_error_mask_hash( $hash, $global === '$_COOKIE' ) : $hash;
			$parameters .= "$separator$global: $separator".var_export( $hash, true ).$separator;
		}
	}
	$parameters = preg_replace( "/\n/", $separator.$indent, $parameters );

	return bit_error_mask_text( $pMessage.$parameters.$separator.$separator.'$_SERVER: '.var_export( bit_error_mask_hash( $_SERVER ), true ) );
}

function bit_error_email ( $pSubject, $pMessage, $pGlobalVars=[] ) {
	// You can prevent sending of error emails by adding define('ERROR_EMAIL', ''); in your config/kernel/config_inc.php
	// ERROR_EMAIL if set; else the site administrator's address (BitSystem::getErrorEmail(): the Server settings' sender address, then the web
	// server's admin address) once the database can answer; else the web server's admin address
	global $gBitSystem;
	if( \defined( 'ERROR_EMAIL' ) ) {
		$errorEmail = ERROR_EMAIL;
	} elseif( !empty( $gBitSystem ) && \is_object( $gBitSystem ) && $gBitSystem->isDatabaseValid() ) {
		$errorEmail = $gBitSystem->getErrorEmail();
	} else {
		$errorEmail = !empty( $_SERVER['SERVER_ADMIN'] ) ? $_SERVER['SERVER_ADMIN'] : null;
	}

	if( !empty( $errorEmail ) ) {
		mail( $errorEmail, $pSubject, bit_error_email_body( $pMessage, $pGlobalVars ) );
	}
}

function bit_error_handler ( $errno, $errstr, $errfile, $errline, $errcontext=null ) {
	// error_reporting() === 0 if code was prepended with @

	$reportingLevel = error_reporting();
	if( $reportingLevel !== 0 && !strpos( $errfile, 'templates_c' ) ) {
		$errType = 'Error';
		$isReported = true;
		switch ($errno) {
			case E_ERROR: $errType = 'FATAL ERROR'; break;
			case E_WARNING: $isReported = $reportingLevel & E_WARNING; $errType = 'WARNING'; break;
			case E_PARSE: $isReported = $reportingLevel & E_PARSE; $errType = 'PARSE'; break;
			case E_NOTICE: $isReported = $reportingLevel & E_NOTICE; $errType = 'NOTICE'; break;
			case E_CORE_ERROR: $isReported = $reportingLevel & E_CORE_ERROR; $errType = 'CORE_ERROR'; break;
			case E_CORE_WARNING: $isReported = $reportingLevel & E_CORE_WARNING; $errType = 'CORE_WARNING'; break;
			case E_COMPILE_ERROR: $isReported = $reportingLevel & E_COMPILE_ERROR; $errType = 'COMPILE_ERROR'; break;
			case E_COMPILE_WARNING: $isReported = $reportingLevel & E_COMPILE_WARNING; $errType = 'COMPILE_WARNING'; break;
			case E_USER_ERROR: $isReported = $reportingLevel & E_USER_ERROR; $errType = 'USER_ERROR'; break;
			case E_USER_WARNING: $isReported = $reportingLevel & E_USER_WARNING; $errType = 'USER_WARNING'; break;
			case E_USER_NOTICE: $isReported = $reportingLevel & E_USER_NOTICE; $errType = 'USER_NOTICE'; break;
			case E_RECOVERABLE_ERROR: $isReported = $reportingLevel & E_RECOVERABLE_ERROR; $errType = 'RECOVERABLE_ERROR'; break;
			case E_DEPRECATED: $isReported = $reportingLevel & E_DEPRECATED; $errType = 'DEPRECATED'; break;
			case E_USER_DEPRECATED: $isReported = $reportingLevel & E_USER_DEPRECATED; $errType = 'USER_DEPRECATED'; break;
			default: $errType = 'Error '.$errno; break;

		}

		if( $isReported ) {
//eb( $isReported, $errType, $errno, $reportingLevel, $errfile );
			$errorSubject = 'PHP '.$errType.' on '.php_uname( 'n' ).': '.$errstr;
			$errorString = $errType." [#$errno]: $errstr \n in $errfile on line $errline\n\n".bit_error_string( [ 'errno'=>$errno, 'db_msg'=>$errType ] );
			if( \defined( 'IS_LIVE' ) && IS_LIVE ) {
				if( \defined( 'ERROR_EMAIL' ) ) {
					// Send an e-mail to the administrator
					bit_error_email( $errorSubject, $errorString );
				} else {
					error_log( $errorString );
				}
			} else {
				if( $errType == E_ERROR ) {
					eb( $errorSubject, $errorString );
				} else {
					bt( $errorSubject );
				}
			}
		}
	 }

	// Execute PHP's internal error handler
	return false;
}

function bit_shutdown_handler() {
	$isError = false;
	$error = error_get_last();

	if( $error && $error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_USER_ERROR) ){
		header( "HTTP/1.0 500 Internal Server Error" );
		print "Internal Server Error";
		bit_error_handler( $error['type'], $error['message'], $error['file'], $error['line'] );
	}

	// Safety net for any code path that leaves a transaction open when the request ends -
	// fatal errors, aborted connections, and timeouts all reach here but skip any try/catch
	// in the code that started the transaction, so StartTrans()/CompleteTrans() pairs with
	// no RollbackTrans() fallback can otherwise orphan a Firebird
	// transaction indefinitely.
	// NOTE: check transOff, not transCnt - the PDO driver (adodb-pdo.inc.php beginTrans())
	// delegates to an internal $_driver sub-object and increments transCnt *there*, not on
	// $gBitDb->mDb itself, so transCnt is unreliable here. transOff is set directly on
	// whichever object StartTrans() was called on, so it doesn't have this problem.
	// Confirmed empirically 2026-07-31, not assumed - see feedback_adodb_transcnt_pdo memory.
	global $gBitDb;
	if( isset( $gBitDb ) && is_object( $gBitDb ) && !empty( $gBitDb->mDb->transOff ) ) {
		$gBitDb->RollbackTrans();
	}

	// Same safety net for the installer specifically: $gBitDb isn't set during install (that's
	// exactly why install_packages.php opens its own connection), so the check above never
	// catches a fatal mid-install. Without this, a fatal there leaves the transaction genuinely
	// orphaned - php-fpm workers reuse persistent DB connections across requests, so "the
	// connection will close and roll back on its own" doesn't hold; the transaction stays open,
	// attached, and idle until that specific worker process is killed, and can block later
	// DDL/DML that touches the same rows in the meantime (confirmed empirically 2026-08-19: a
	// leftover open transaction from an earlier install fatal blocked an unrelated cleanup query
	// for minutes until the attachment was killed by hand via MON$ATTACHMENTS).
	global $gBitInstaller;
	if( isset( $gBitInstaller ) && is_object( $gBitInstaller ) && !empty( $gBitInstaller->mDb ) && !empty( $gBitInstaller->mDb->mDb->transOff ) ) {
		$gBitInstaller->mDb->RollbackTrans();
	}
}

register_shutdown_function('Bitweaver\bit_shutdown_handler');

function bit_display_error( $pLogMessage, $pSubject, $pFatal = true ) {
	global $gBitSystem;

	$pLogMessage = bit_error_mask_text( $pLogMessage );

	if( $pFatal ) {
		header( $_SERVER["SERVER_PROTOCOL"].' '.HttpStatusCodes::getMessageForCode( HttpStatusCodes::HTTP_INTERNAL_SERVER_ERROR ) );
	}

	error_log( $pLogMessage );

	if( ( !\defined( 'IS_LIVE' ) || !IS_LIVE ) ) {
		print '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "DTD/xhtml1-strict.dtd">
			<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">
			<head>
				<title>bitweaver - White Screen of Death</title>
			</head>
			<body style="background:#fff; font-family:monospace;">';
// 		print "<h1>Upgrade Beta 1 to Beta 2</h1>If you are getting this error because you just upgraded your bitweaver from Beta 1 to Beta 2, please follow this link to the installer, which will guide you through the upgrade process: <a href='".BIT_ROOT_URL."install/install.php?step=4'>Upgrade Beta 1 to Beta 2</a>";
		print "<h1 style=\"color:#900; font-weight:bold;\">You are running bitweaver in TEST mode</h1>\n";
		print "
			<ul>
				<li><a href='http://sourceforge.net/tracker/?func=add&amp;group_id=141358&amp;atid=749176'>Click here to log a bug</a>, if this appears to be an error with the application.</li>
				<li><a href='".BIT_ROOT_URL."install/install.php'>Go here to begin the installation process</a>, if you haven't done so already.</li>
				<li>To hide this message, please <strong>set the IS_LIVE constant to true</strong> in your config/kernel/config_inc.php file.</li>
			</ul>
			<hr />
		";
		print "<pre>".$pLogMessage."</pre>";
		print "<hr />";
		print "</body></html>";
	} else {
		bit_error_email ( $pSubject, $pLogMessage );
	}

	if( $pFatal ) {
		die();
	}
}

function bit_error_string( $iDBParms = [] ) {
	global $gBitDb;
	global $gBitUser;
	global $argv;

	$separator = "\n";
	$indent = "  ";

	$date = date("D M d H:i:s Y"); // [Tue Sep 24 12:19:20 2002] [error]

	$acctStr = is_a( $gBitUser, 'BitUser' ) ? "ID: ".$gBitUser->mInfo['user_id']." - Login: ".$gBitUser->mInfo['login']." - e-mail: ".$gBitUser->mInfo['email'] : "User unknown";

	$info  = "{$indent}[ - ".BIT_MAJOR_VERSION.".".BIT_MINOR_VERSION.".".BIT_SUB_VERSION." ".BIT_LEVEL." - ] [ $date ]".$separator;
	$info .= "$indent-----------------------------------------------------------------------------------------------$separator";
	$info .= "$indent#### USER AGENT: ".$_SERVER['HTTP_USER_AGENT'].$separator;
	$info .= "$indent#### ACCT: $acctStr$separator";
	$uri = '';
	if( !empty( $_SERVER['SCRIPT_URI'] ) ) {
		$uri = $_SERVER['SCRIPT_URI'].(!empty($_SERVER['QUERY_STRING'])?'?'.$_SERVER['QUERY_STRING']:'').$separator;
	} elseif( !empty( $_SERVER['REQUEST_URI'] ) ) {
		$uri =  $_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
	} elseif( !empty( $argv ) ) {
		$uri = \implode( ' ', $argv );
	}

	$info .= "$indent#### URL: $uri$separator";
	if( isset($_SERVER['HTTP_REFERER'] ) ) {
		$info .= $indent."#### REFERRER: $_SERVER[HTTP_REFERER]".$separator;
	}
	$info .= $indent."#### HOST: $_SERVER[HTTP_HOST]".$separator;
	$info .= $indent."#### IP: $_SERVER[REMOTE_ADDR]".$separator;
	if( !empty( $gBitDb ) ) {
		$info .= "$indent#### DB: ".$gBitDb->mDb->databaseType.'://'.$gBitDb->mDb->user.'@'.$gBitDb->mDb->host.'/'.$gBitDb->mDb->database.$separator;
	}

	if( $gBitDb && isset( $php_errormsg ) ) {
		$info .= "$indent#### PHP: $php_errormsg$separator";
	}

	if ( !empty( $iDBParms['sql'] ) ) {
		$badSpace = [ "\n", "\t" ];
		$info .= "$indent#### SQL: ".str_replace($badSpace, ' ', $iDBParms['sql']).$separator;
		if( is_array( $iDBParms['p2'] ) ) {
			$info .= "{$indent}[".implode( ', ', $iDBParms['p2'] ).']'.$separator;
		}
	}

	$errno = !empty( $iDBParms['errno'] ) ? 'Errno: '.$iDBParms['errno'] : '';
	if( !empty( $iDBParms['db_msg'] ) ) {
		$info .= "$indent#### ERROR CODE: $errno  Message: ".$iDBParms['db_msg'];
	}

	$stackTrace = bit_stack();

	//multiline expressions matched
	if( preg_match_all( "/.*adodb_error_handler\([^\}]*\)(.+\}.+)/ms", $stackTrace, $match )) {
		$stackTrace = $match[1][0];
	}

	$ret = $info.$separator.$separator.$stackTrace.$separator.$separator;

	return bit_error_mask_text( $ret );
}

if (!function_exists('bt')) {	// Make sure another backtrace function does not exist
function bt() {
	vvd( func_get_args() );
	print "<pre>\t".date( "Y-m-d H:i:s" )."\n".bit_stack()."</pre>\n";
}
}	// End if function_exists('bt')

function bit_stack( $pDepth = 999 ) {
	$s = '';

	if (PHPVERSION() >= 4.3) {

		$MAXSTRLEN = 128;

		$traceArr = debug_backtrace();
		array_shift($traceArr);
		$tabs = \sizeof($traceArr)-1;
		$indent = '';
		$sClass = '';

		$levels = $pDepth;
		foreach ($traceArr as $arr) {
			$levels -= 1;
			if( $levels < 0 ) {
				break;
			}

			$args = [];
			for ($i=0; $i <= $tabs; $i++) {
				$indent .= '}';
			}
			$tabs -= 1;
			if ( isset($arr['class']) ) {
				$sClass .= $arr['class'].'::';
			}
			if ( isset($arr['args']) ) {
				// the password is the third argument of Connect(), PConnect(), NConnect() and new PDO()
				$hidePassword = preg_match( '/^(p|n)?connect$|^_p?connect$/i', $arr['function'] ) || ( ( $arr['class'] ?? '' ) === 'PDO' && $arr['function'] === '__construct' );
				foreach( $arr['args'] as $argNo => $v ) {
					if( $hidePassword && $argNo === 2 ) {
						$args[] = '********';
					} elseif (\is_null($v) ) {
						$args[] = 'null';
					} elseif (\is_array($v)) { $args[] = 'Array['.\sizeof($v).']';
					} elseif (\is_object($v)) { $args[] = 'Object:'.$v::class;
					} elseif (\is_bool($v)) { $args[] = $v ? 'true' : 'false';
					} else {
						$v = (string) @$v;
						$str = htmlspecialchars(substr($v,0,$MAXSTRLEN));
						if (\strlen($v) > $MAXSTRLEN) $str .= '...';
						$args[] = $str;
					}
				}
			}
			if( !preg_match( "*include*", $arr['function'] ) && !preg_match( "*silentlog*", strtolower( $arr['function'] ) ) ) {
				$s .= "\n    ".$indent.'    -> ';
				$s .= $sClass.$arr['function'].'('.implode(', ',$args).')';
			}
			$s .= "\n    $indent";
			$s .= @\sprintf(" LINE: %4d, %s", !empty($arr['line']) ? $arr['line'] : 'none', !empty($arr['file']) ? $arr['file'] : 'none');
			$indent = '';
		}
		$s .= "\n";
	}
	return $s;
}

// variable argument var dump
function vvd() {
	for( $i = 0; $i < \func_num_args(); $i++ ) {
		vd( func_get_arg( $i ) );
	}
}

// var dump variable in something nicely readable in web browser
function vd( $pVar, $pGlobals=false, $pDelay=false ) {
	global $gBitSystem;
	ob_start();
	if( $pGlobals ) {
		print '<h2>$pVar</h2>';
	}
	print vc( $pVar );
	if( $pGlobals ) {
		if( !empty( $_GET )) {
			print '<h2>$_GET</h2>';
			print vc( $_GET );
		}
		if( !empty( $_POST )) {
			print '<h2>$_POST</h2>';
			print vc( $_POST );
		}
		if( !empty( $_FILES )) {
			print '<h2>$_FILES</h2>';
			print vc( $_FILES );
		}
		if( !empty( $_COOKIE )) {
			print '<h2>$_COOKIE</h2>';
			print vc( $_COOKIE );
		}
	}
	if($pDelay) {
		$gBitSystem->mDebugHtml .= ob_get_contents();
		ob_end_clean();
	} else {
		ob_end_flush();
	}
	flush();
}

// variable argument var dump
function vvc() {
	$ret = '';
	for( $i = 0; $i < func_num_args(); $i++ ) {
		$ret .= vc( func_get_arg( $i ), false );
	}
	return $ret;
}

// var capture variable in something nicely readable in web browser
function vc( $iVar, $pHtml=true ) {
	ob_start();
	if( \is_object( $iVar ) ) {
		if( isset( $iVar->mDb ) ) {
			unset( $iVar->mDb );
		}
	}

	// xdebug rocks!
	if( extension_loaded( 'xdebug' ) ) {
		if( empty( $pHtml ) ) {
			print_r( $iVar );
		} else {
			var_dump( $iVar );
		}
	} elseif( $pHtml && !empty( $_SERVER['HTTP_USER_AGENT'] ) && $_SERVER['HTTP_USER_AGENT'] != 'cron' && ((is_object( $iVar ) && !empty( $iVar )) || is_array( $iVar )) ) {
		include_once KERNEL_PKG_INCLUDE_PATH.'dBug/dBug.php';
		new \dBug( $iVar, "", false );
	} else {
		print '<pre>';
		if( \is_object( $iVar ) ) {
			var_dump( $iVar );
		} elseif( is_string( $iVar ) && !empty( $_SERVER['HTTP_USER_AGENT'] ) && $_SERVER['HTTP_USER_AGENT'] != 'cron' ) {
			var_dump( htmlentities( $iVar ) );
		} else {
			var_dump( $iVar );
		}
		print "</pre>\n";
	}
	$ret = ob_get_contents();
	ob_end_clean();
	return "$ret\n";
}

function va( $iVar ) {
	$dbg = var_export($iVar, 1);
	$dbg = highlight_string( "<?\n$dbg\n?>", 1);
	echo "<div><span style='background-color:black;color:white;padding:.5ex;font-weight:bold;'>Var Anatomy</div>";
	echo "<div style='border:1px solid black;padding:2ex;background-color:#efe6d6;'>$dbg</div>";
}

/**
 * bitdebug display an debug output when $gDebug is set to true
 *
 * @param string $pMessage Message to display
 * @access public
 * @return void
 */
function bitdebug( string $pMessage ): void {
	global $gDebug;
	if( !empty( $gDebug )) {
		echo "<pre>$pMessage</pre>";
	}
}