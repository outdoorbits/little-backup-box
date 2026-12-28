<!doctype html>

<?php
/*
# Author: Stefan Saam, github@saams.de

#######################################################################
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.

# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.

# You should have received a copy of the GNU General Public License
# along with this program.  If not, see <http://www.gnu.org/licenses/>.
#######################################################################*/

$WORKING_DIR=dirname(__FILE__);
$config = parse_ini_file($WORKING_DIR . "/config.cfg", false);
$constants = parse_ini_file($WORKING_DIR . "/constants.sh", false);

$theme = $config["conf_THEME"];
$background = $config["conf_BACKGROUND_IMAGE"] == ""?"":"background='" . $constants["const_MEDIA_DIR"] . "/" . $constants["const_BACKGROUND_IMAGES_DIR"] . "/" . $config["conf_BACKGROUND_IMAGE"] . "'";

include("sub-i18n-loader.php");

include("sub-logmonitor.php");

$run_command	= false;

# expected parameters:
# CMD: "update", "format", "f3"
# optional parameters:
# PARAM1, PARAM2

function doFlush() {
		if (!headers_sent()) {
			// Disable gzip in PHP.
			ini_set('zlib.output_compression', 0);

			// Force disable compression in a header.
			// Required for flush in some cases (Apache + mod_proxy, nginx, php-fpm).
			header('Content-Encoding: none');
		}

		// Fill-up buffer (should be enough in most cases).
		echo str_pad('', ini_get('output_buffering')),"\n";

		// Flush all buffers.
		do {
			$flushed = @ob_end_flush();
		} while ($flushed);

		@ob_flush();
		flush();
	}

ob_implicit_flush(true);
ob_start();
doFlush();
?>

<html lang="<?php echo $config["conf_LANGUAGE"]; ?>" data-theme="<?php echo $theme; ?>">

<head>
	<?php
		include "${WORKING_DIR}/sub-standards-header-loader.php";
	?>
	<script src="js/logmonitor.js"></script>
</head>

<body <?php echo $background; ?> onload="refreshLogMonitor()">
<?php include "${WORKING_DIR}/sub-standards-body-loader.php"; ?>

<?php

if (count($_GET) > 0) {
	$INPUT	= $_GET;
} else {
	$INPUT	= $_POST;
}
// allowed parameters
$PWD						= isset($INPUT['PWD']) ? $INPUT['PWD'] : '';
$MAIL_ASKED					= isset($INPUT['MAIL_ASKED']) ? $INPUT['MAIL_ASKED'] : '';

$MAIL_RESULT	= isset($INPUT['MAIL_RESULT']);

$BACK_URL		= isset($INPUT['BACK_URL']) ? $INPUT['BACK_URL'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/');
$BACK_URL		= parse_url($BACK_URL, PHP_URL_PATH) ?: '/';

$CMD			= isset($INPUT['CMD']) ? $INPUT['CMD'] : '';
$PARAM1			= isset($INPUT['PARAM1']) ? $INPUT['PARAM1'] : '';
$PARAM2			= isset($INPUT['PARAM2']) ? $INPUT['PARAM2'] : '';

if (!in_array($PARAM1, ['', '-', ' '], true) and !preg_match('/^[a-zA-Z0-9]+$/D', $PARAM1)) {
	http_response_code(400);
	exit('Invalid PARAM1');
}

switch($CMD) {
	case 'update':
		$CMD_HEADER			= L::cmd_update_header;
		$INFO_TEXT			= L::cmd_update_warning;
		$CMD_DESCRIPTION	= "";
		$PASSWORD_REQ		= True;
		$ALLOW_MAIL_RESULT	= False;
		break;

	case 'update_development':
		$CMD_HEADER			= L::cmd_update_development_header;
		$INFO_TEXT			= L::cmd_update_development_warning;
		$CMD_DESCRIPTION	= "";
		$PASSWORD_REQ		= True;
		$ALLOW_MAIL_RESULT	= False;
		break;

	case 'update_libraw':
		$CMD_HEADER			= L::cmd_update_libraw_header;
		$INFO_TEXT			= L::cmd_update_libraw_warning;
		$CMD_DESCRIPTION	= "";
		$PASSWORD_REQ		= True;
		$ALLOW_MAIL_RESULT	= True;
		break;

	case 'fsck':
		$CMD_HEADER			= L::cmd_fsck_header;
		$INFO_TEXT			= L::cmd_fsck_warning;
		$CMD_DESCRIPTION	= "";
		$PASSWORD_REQ		= ($PARAM2 == 'repair');
		$ALLOW_MAIL_RESULT	= True;
		break;

	case 'format':
		$CMD_HEADER			= L::cmd_format_header;
		$INFO_TEXT			= L::cmd_format_warning;
		$CMD_DESCRIPTION	= L::cmd_format_description.": <ul class='danger'><li>" . L::cmd_format_header . ": " . htmlspecialchars($PARAM1) . " &rarr; " . htmlspecialchars($PARAM2) . "</li></ul>";
		$PASSWORD_REQ		= True;
		$ALLOW_MAIL_RESULT	= True;
		break;

	case 'f3':
		$CMD_HEADER			= L::cmd_no_cmd;
		$INFO_TEXT			= "";
		$CMD_DESCRIPTION	= "";
		$PASSWORD_REQ		= False;
		$ALLOW_MAIL_RESULT	= False;

		switch($PARAM2) {
			case 'f3probe_non_destructive':
				$CMD_HEADER			= L::cmd_f3_header;
				$INFO_TEXT			= L::cmd_f3_warning_non_destructive;
				$CMD_DESCRIPTION	= L::cmd_f3_description.": <ul class='danger'><li>" . L::cmd_f3_header . ": " . htmlspecialchars($PARAM1) . " &rarr; " . L::cmd_f3_description_non_destructive . "</li></ul>";
				$PASSWORD_REQ		= True;
				$ALLOW_MAIL_RESULT	= True;
				break;

			case 'f3probe_destructive':
				$CMD_HEADER			= L::cmd_f3_header;
				$INFO_TEXT			= L::cmd_f3_warning_destructive;
				$CMD_DESCRIPTION	= L::cmd_f3_description.": <ul class='danger'><li>" . L::cmd_f3_header . ": " . htmlspecialchars($PARAM1) . " &rarr; " . L::cmd_f3_description_destructive . "</li></ul>";
				$PASSWORD_REQ		= True;
				$ALLOW_MAIL_RESULT	= True;
				break;
		}
		break;

			case 'comitup_reset':
				$CMD_HEADER			= L::config_comitup_section;
				$INFO_TEXT			= '';
				$CMD_DESCRIPTION	= L::config_comitup_text;
				$PASSWORD_REQ		= True;
				$ALLOW_MAIL_RESULT	= True;
				break;
	default:
		$CMD_HEADER			= L::cmd_no_cmd;
		$INFO_TEXT			= "";
		$CMD_DESCRIPTION	= "";
		$PASSWORD_REQ		= False;
		$ALLOW_MAIL_RESULT	= False;
}

$PASSWORD_ASK	= false;
if ($PASSWORD_REQ) {
	if ($PWD !== '') {
		$PASSWORD_ASK	= ($PWD !== base64_decode($config['conf_PASSWORD']));
	} else {
		$PASSWORD_ASK	= true;
	}
}

$MAIL_ASK = false;
if ($ALLOW_MAIL_RESULT and ($MAIL_ASKED == '')) {
	$MAIL_ASK	= (
		(strlen($config['conf_SMTP_SERVER']) > 0) and
		(strlen($config['conf_SMTP_PORT']) > 0) and
		(strlen($config['conf_MAIL_SECURITY']) > 0) and
		(strlen($config['conf_MAIL_USER']) > 0) and
		(strlen($config['conf_MAIL_PASSWORD']) > 0) and
		(strlen($config['conf_MAIL_FROM']) > 0) and
		(strlen($config['conf_MAIL_TO']) > 0)
	);
}

if (isset($CMD_HEADER)) {
?>

	<h1><?php echo $CMD_HEADER; ?></h1>
	<p>
		<b><u><?php echo $INFO_TEXT; ?></u></b><br>

		<?php echo $CMD_DESCRIPTION; ?><br>
	</p>

	<?php
		if ($PASSWORD_ASK or $MAIL_ASK) {
// 			password check necessary
			if (base64_decode($config['conf_PASSWORD']) != "") {
	?>
			<form action="<?php echo htmlspecialchars($_SERVER['SCRIPT_NAME']); ?>" method="POST">
				<input type="hidden" name="BACK_URL" value="<?php echo htmlspecialchars($BACK_URL); ?>">
				<input type="hidden" name="CMD" value="<?php echo htmlspecialchars($CMD); ?>">
				<input type="hidden" name="PARAM1" value="<?php echo htmlspecialchars($PARAM1); ?>">
				<input type="hidden" name="PARAM2" value="<?php echo htmlspecialchars($PARAM2); ?>">

				<div class="card" style="margin-top: 2em;">

					<?php
						if ($MAIL_ASK) {
							echo '<input type="hidden" name="MAIL_ASKED" value="1">';
							echo '<input type="checkbox" name="MAIL_RESULT" id="MAIL_RESULT" checked>&nbsp;';
							echo '<label for="MAIL_RESULT">' . L::cmd_mail_result . ':</label><br>';
						}
					?>

					<?php
						if ($PASSWORD_ASK) {
							echo '<label for="PWD">' . L::cmd_input_password . ':</label>';
							echo '<input type="password" size="20" name="PWD" id="PWD"><br>';
						}
					?>

					<button style="margin-top: 2em;" type="submit" name="upload_settings"><?php echo L::cmd_execute; ?></button>
				</div>
			</form>
	<?php
			} else {
	?>
				<div class="card" style="margin-top: 2em;">
					<?php echo l::cmd_password_input_info . "<br><a href ='/setup.php'>" . l::cmd_password_set_link . '</a>'; ?><br>
				</div>
	<?php
			}
			?>
				<p>
					<a href="<?php echo htmlspecialchars($BACK_URL); ?>"><?php echo L::cmd_link_text_home; ?></a>
				</p>
			<?php
		} elseif (isset($CMD)) {
//  			run command later
			$run_command	= true;
			logmonitor(sourcefile: $constants['const_CMD_LOGFILE'], title: '', allow_logfile_operations: true);
			?>
		<p>
			<a href="<?php echo htmlspecialchars($BACK_URL); ?>"><?php echo L::cmd_link_text_home_running; ?></a>
		</p>
	<?php
		}
}
	?>
</body>
</html>

<?php
doFlush();
if ($run_command) {exec_command($CMD, $PARAM1, $PARAM2, $MAIL_RESULT);}

function exec_command($CMD, $PARAM1, $PARAM2, $MAIL_RESULT) {
	# call this function at the end of the code: if $MAIL_RESULT==true the script will wait until the process is finished

	$WORKING_DIR=dirname(__FILE__);
	$config = parse_ini_file($WORKING_DIR . "/config.cfg", false);
	$constants = parse_ini_file($WORKING_DIR . "/constants.sh", false);

	$theme = $config["conf_THEME"];
	$background = $config["conf_BACKGROUND_IMAGE"] == ""?"":"background='/img/backgrounds/" . $config["conf_BACKGROUND_IMAGE"] . "'";

// 			allowed parameters

			if ($CMD == '') {
				echo 'NOT AUTHORISED</body</html>';
				exit('NOT AUTHORISED');
			}

	if ($CMD !== '') {

		switch($CMD) {
			case 'update':
				$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_update_start1 . "' ':" . L::box_cmd_update_start2 . "'";
				$COMMAND_LINE	.= ";sudo -u pi curl -sSL https://raw.githubusercontent.com/outdoorbits/little-backup-box/main/install-little-backup-box.sh -o ~pi/install-little-backup-box.sh";
				$COMMAND_LINE	.= ";sudo -u pi bash ~pi/install-little-backup-box.sh main";
				break;

			case 'update_development':
				$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_update_start1 . "' ':" . L::box_cmd_update_start2 . "'";
				$COMMAND_LINE	.= ";sudo -u pi curl -sSL https://raw.githubusercontent.com/outdoorbits/little-backup-box/development/install-little-backup-box.sh -o ~pi/install-little-backup-box.sh";
				$COMMAND_LINE	.= ";sudo -u pi bash ~pi/install-little-backup-box.sh development";
				break;

			case 'update_libraw':
				$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_update_start1 . "' ':" . L::box_cmd_update_start2 . "'";
				$COMMAND_LINE	.= ";sudo bash $WORKING_DIR/mods/update_libraw.sh";
				$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_update_stop1 . "' ':" . L::box_cmd_update_stop2 . "'";
				break;

			case 'fsck':
				$DEVICE_FSTYPE	= exec("sudo lsblk -p -P -o PATH,MOUNTPOINT,UUID,FSTYPE | grep ".escapeshellarg("/dev/".$PARAM1));
				$DEVICE_FSTYPE	= explode('FSTYPE=',$DEVICE_FSTYPE)[1];
				$DEVICE_FSTYPE	= explode('"',$DEVICE_FSTYPE)[1];

				if ($PARAM2 == 'repair') {
					if ($DEVICE_FSTYPE	== 'exfat') {
						$MAIN_COMMAND	= "fsck.$DEVICE_FSTYPE -p ".escapeshellarg("/dev/".$PARAM1);
					}
					else {
						$MAIN_COMMAND	= "fsck.$DEVICE_FSTYPE -f -p ".escapeshellarg("/dev/".$PARAM1);
					}
				}
				else {
// 					check only
					$MAIN_COMMAND	= "fsck.$DEVICE_FSTYPE ".escapeshellarg("/dev/".$PARAM1);
				}

				$COMMAND_LINE	=  "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_fsck_start1 . "' ':" . L::box_cmd_fsck_start2 . "' " . escapeshellarg(":" . $PARAM2);
				$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
				$COMMAND_LINE	.= ";echo ''";
				$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
				$COMMAND_LINE	.= ";echo ''";
				$COMMAND_LINE	.= ";echo 'FINISHED.'";
				$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_fsck_stop1 . "' ':" . L::box_cmd_fsck_stop2 . "' " . escapeshellarg(":" . $PARAM2);
				break;

			case 'format':
				if (($PARAM1 !== "-") and ($PARAM1 !== " ") and ($PARAM2 !== "-") and ($PARAM2 !== " ")) {
					if ($PARAM2 == "FAT32") {
						$MAIN_COMMAND	= "mkfs.vfat -v -I -F32 ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "exFAT") {
						$MAIN_COMMAND	= "mkfs.exfat ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "NTFS (compression enabled)") {
						$MAIN_COMMAND	= "mkfs.ntfs --enable-compression --force --verbose ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "NTFS (no compression)") {
						$MAIN_COMMAND	= "mkfs.ntfs --force --verbose ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "Ext4") {
						$MAIN_COMMAND	= "mkfs.ext4 -v -F ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "Ext3") {
						$MAIN_COMMAND	= "mkfs.ext3 -v -F ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "HFS Plus") {
						$MAIN_COMMAND	= "mkfs.hfsplus ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck.hfsplus ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					elseif ($PARAM2 == "HFS") {
						$MAIN_COMMAND	= "mkfs.hfs ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_start1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fdisk -l ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";lsblk -f ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo fsck.hfs ".escapeshellarg("/dev/".$PARAM1);
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_format_stop1 . "' ".escapeshellarg(":".$PARAM1.": ".$PARAM2)." ':" . L::box_cmd_format_stop2 . "'";
					}

					else {
						$COMMAND_LINE	= '';
					}

				} else {
					$COMMAND_LINE	= '';
				}
				break;

			case 'f3':
				switch($PARAM2) {
					case 'f3probe_non_destructive':
						$MAIN_COMMAND	= "f3probe --time-ops ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_f3_probe_start1 . "' ".escapeshellarg(":".$PARAM1.": " . L::box_cmd_f3_probe_non_destructive)." ':" . L::box_cmd_f3_probe_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_f3_probe_stop1 . "' ".escapeshellarg(":".$PARAM1.": " . L::box_cmd_f3_probe_non_destructive)." ':" . L::box_cmd_f3_probe_stop2 . "'";
						break;

					case 'f3probe_destructive':
						$MAIN_COMMAND	= "f3probe --destructive --time-ops ".escapeshellarg("/dev/".$PARAM1);

						$COMMAND_LINE	= "sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_f3_probe_start1 . "' ".escapeshellarg(":".$PARAM1.": " . L::box_cmd_f3_probe_destructive)." ':" . L::box_cmd_f3_probe_start2 . "'";
						$COMMAND_LINE	.= ";echo " . escapeshellarg("sudo $MAIN_COMMAND");
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
						$COMMAND_LINE	.= ";echo ''";
						$COMMAND_LINE	.= ";echo 'FINISHED.'";
						$COMMAND_LINE	.= ";sudo python3 $WORKING_DIR/lib_display.py ':" . L::box_cmd_f3_probe_stop1 . "' ".escapeshellarg(":".$PARAM1.": " . L::box_cmd_f3_probe_destructive)." ':" . L::box_cmd_f3_probe_stop2 . "'";
						break;

					default:
						$COMMAND_LINE	= "";
				}
				break;

			case 'comitup_reset':
				$MAIN_COMMAND	= "$WORKING_DIR/comitup-reset.sh";

				$COMMAND_LINE	= "cat $MAIN_COMMAND | grep '^[^# ]'";
				$COMMAND_LINE	.= ";echo ''";
				$COMMAND_LINE	.= ";sudo $MAIN_COMMAND";
				$COMMAND_LINE	.= ";echo ''";
				$COMMAND_LINE	.= ";echo 'FINISHED.'";
				break;

			default:
				$COMMAND_LINE	= "";
		}

		# write lockfile
		$lockfile = fopen($constants["const_CMD_RUNNER_LOCKFILE"],"w");
			fwrite($lockfile, $COMMAND_LINE);
			fclose($lockfile);

		# start command in background
		$PID = intval(shell_exec(sprintf(
			'sh -c %s > %s 2>&1 & echo $!',
			escapeshellarg($COMMAND_LINE),
			escapeshellarg($constants['const_CMD_LOGFILE'])
		)));

		# mail result
		if ($MAIL_RESULT) {
			# wait for process and send mail in background, so the HTTP request can finish
			$MAIL_CMD = 'while ps -p ' . intval($PID) . ' 2>/dev/null; do sleep 1; done; '
						. 'sudo python3 ' . $WORKING_DIR . '/lib_mail.py '
							. escapeshellarg($CMD . ' ' . $PARAM1 . ' ' . $PARAM2) . ' '
							. '"$(cat ' . escapeshellarg($constants['const_CMD_LOGFILE']) . ')"';
			shell_exec(sprintf('sh -c %s > /dev/null 2>&1 &', escapeshellarg($MAIL_CMD)));

		}

		unlink($constants["const_CMD_RUNNER_LOCKFILE"]);
	}

}
?>
