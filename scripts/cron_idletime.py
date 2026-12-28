#!/usr/bin/env python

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
#######################################################################

import os
from pathlib import Path
import subprocess
import time

import lib_language
import lib_poweroff
import lib_setup
import lib_system

class idletime(object):
	def __init__(self):
		#definitions
		self.WORKING_DIR	= os.path.dirname(__file__)
		self.ApacheAccessLogfile				= '/var/log/apache2/lbb-access.log'
		self.ApacheRcloneAccessLogfile			= '/var/log/apache2/rclone-access.log'
		self.proftpdAccessLogfile				= '/var/log/proftpd/proftpd.log'
		self.smbdAccessLogfile					= '/var/log/samba/log.smbd'

		# clock jump detection, file is lost on reboot
		self.ClockOffsetFile					= '/run/lbb_idletime_clock_offset'
		self.ClockJumpToleranceSec				= 10

		#objects
		self.__setup	= lib_setup.setup()
		self.__lan		= lib_language.language()

		#setup
		self.conf_POWER_OFF_IDLE_TIME	= self.__setup.get_val('conf_POWER_OFF_IDLE_TIME')

		self.const_LOGFILE				= self.__setup.get_val('const_LOGFILE')
		self.const_CMD_RUNNER_LOCKFILE	= self.__setup.get_val('const_CMD_RUNNER_LOCKFILE')
		self.const_IDLETIME_LOCKFILE	= self.__setup.get_val('const_IDLETIME_LOCKFILE')

	def __clock_jumped(self, CompareTime):
		# uptime is independent of the system clock, so (clock - uptime) only changes if the clock is set
		ClockOffset	= CompareTime - lib_system.get_uptime_sec()

		try:
			with open(self.ClockOffsetFile, 'r') as f:
				ClockOffsetOld	= float(f.read())
		except (OSError, ValueError):
			ClockOffsetOld	= ClockOffset

		with open(self.ClockOffsetFile, 'w') as f:
			f.write(str(ClockOffset))

		return(abs(ClockOffset - ClockOffsetOld) > self.ClockJumpToleranceSec)

	def __repair_logfile_timestamps(self, CompareTime, ClockJumped):
		# restart idletime if the clock was set or if a timestamp is in the future
		for Logfile in [
			self.const_LOGFILE,
			self.ApacheAccessLogfile,
			self.ApacheRcloneAccessLogfile,
			self.proftpdAccessLogfile,
			self.smbdAccessLogfile
		]:
			if not os.path.isfile(Logfile):
				continue

			# timestamp in the future, e.g. clock was set back before the first run after boot
			InFuture	= os.stat(Logfile).st_mtime > CompareTime + self.ClockJumpToleranceSec

			# clock set forward: logfiles look too old, clock set back: logfiles are in the future
			if ClockJumped or InFuture:
				os.utime(Logfile)

	def check(self):
		if self.conf_POWER_OFF_IDLE_TIME == 0:
			return('idletime not configured')

		IdleSecToPowerOff	= self.conf_POWER_OFF_IDLE_TIME * 60

		CompareTime	= time.time()

		# system clock changed?
		ClockJumped	= self.__clock_jumped(CompareTime)
		self.__repair_logfile_timestamps(CompareTime, ClockJumped)
		if ClockJumped:
			return('idletime: system clock changed, idletime restarted')

		# lockfile idletime
		if os.path.isfile(self.const_IDLETIME_LOCKFILE):
			return(f'idletime: Blocked by lockfile {self.const_IDLETIME_LOCKFILE}')

		# uptime
		UpTime						= lib_system.get_uptime_sec()
		if UpTime < IdleSecToPowerOff:
			return(f'idletime: uptime < idletime ({UpTime}s < {IdleSecToPowerOff}s)')

		# logfile logmonitor
		LbbLogfileAgeSec			= CompareTime - os.stat(self.const_LOGFILE).st_mtime if os.path.isfile(self.const_LOGFILE) else IdleSecToPowerOff
		if LbbLogfileAgeSec < IdleSecToPowerOff:
			return(f'idletime: logfile logmonitor idletime not reached ({LbbLogfileAgeSec}s < {IdleSecToPowerOff}s)')

		# logfile apache2
		ApacheLogfileAgeSec			= CompareTime - os.stat(self.ApacheAccessLogfile).st_mtime if os.path.isfile(self.ApacheAccessLogfile) else IdleSecToPowerOff
		if ApacheLogfileAgeSec < IdleSecToPowerOff:
			return(f'idletime: logfile apache2 idletime not reached ({ApacheLogfileAgeSec}s < {IdleSecToPowerOff}s)')

		# logfile apache2 rclone gui
		ApacheRcloneLogfileAgeSec	= CompareTime - os.stat(self.ApacheRcloneAccessLogfile).st_mtime if os.path.isfile(self.ApacheRcloneAccessLogfile) else IdleSecToPowerOff
		if ApacheRcloneLogfileAgeSec < IdleSecToPowerOff:
			return(f'idletime: logfile rclone gui idletime not reached ({ApacheRcloneLogfileAgeSec}s < {IdleSecToPowerOff}s)')

		# logfile proftpd
		proftpdLogfileAgeSec		= CompareTime - os.stat(self.proftpdAccessLogfile).st_mtime if os.path.isfile(self.proftpdAccessLogfile) else IdleSecToPowerOff
		if proftpdLogfileAgeSec < IdleSecToPowerOff:
			return(f'idletime: logfile proftpd idletime not reached ({proftpdLogfileAgeSec}s < {IdleSecToPowerOff}s)')

		# logfile smbd (samba)
		smbdLogfileAgeSec			= CompareTime - os.stat(self.smbdAccessLogfile).st_mtime if os.path.isfile(self.smbdAccessLogfile) else IdleSecToPowerOff
		if smbdLogfileAgeSec < IdleSecToPowerOff:
			return(f'idletime: logfile smbd idletime not reached ({smbdLogfileAgeSec}s < {IdleSecToPowerOff}s)')

		# check processes
		for process in [
			['--exact',	'rsync'],
			['--full',	'^[^ ]*gphoto2 --camera'],	# ignore "--auto-detect" (backup waiting for source)
			['--full',	'rclone check'],
			['--full',	'rclone copy'],
			['--full',	'rclone move']
		]:
			if subprocess.run(['/usr/bin/pgrep'] + process).returncode == 0:
				# secure gap between processes by updating timestamp of logfile
				Path(self.const_LOGFILE).touch()

				return(f'idletime: active process={process}')

		# CmdRunnerActive?
		if os.path.isfile(self.const_CMD_RUNNER_LOCKFILE):
			return('idletime: active process=cmd_runner')

		# shutdown
		lib_poweroff.poweroff(Action='poweroff', DisplayMessage=[self.__lan.l('box_poweroff_idle_time_reached')]).poweroff()

if __name__ == "__main__":
	print(idletime().check())
