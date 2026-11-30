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

import base64
import os
import subprocess
import sys

import lib_setup

class start_rclone_gui(object):
	def __init__(self):
		#objects
		self.__setup	= lib_setup.setup()

		#setup
		self.RCLONE_CONFIG_FILE	= f"{self.__setup.get_val('const_MEDIA_DIR')}/{self.__setup.get_val('const_RCLONE_CONFIG_FILE')}"

		self.conf_PASSWORD				= base64.b64decode(self.__setup.get_val('conf_PASSWORD')).decode("utf-8")

	def run(self):
		# kill rclone gui (old rcd style and new gui style)
		for Pattern in ['rclone rcd --rc-web-gui', '/usr/bin/rclone gui ']:
			try:
				subprocess.run(['/usr/bin/pkill', '-f', Pattern])
			except:
				print(f"Error: pkill -f '{Pattern}'")

		# prepare rclone config file
		if not os.path.isfile(self.RCLONE_CONFIG_FILE):
			try:
				open(self.RCLONE_CONFIG_FILE,'w').close()
			except:
				print(f"open({self.RCLONE_CONFIG_FILE},'w')")

		try:
			subprocess.run(['/usr/bin/chmod', '777', self.RCLONE_CONFIG_FILE])
		except:
			print(f"Error: chmod 777 {self.RCLONE_CONFIG_FILE}")

		PassWord	= self.conf_PASSWORD if self.conf_PASSWORD else 'lbb'

		# rclone >= 1.74: GUI and RC API on separate ports, both localhost only (apache proxies 8572/8573)
		Command	= [
			'/usr/bin/rclone', 'gui',
			'--addr', '127.0.0.1:5572',
			'--api-addr', '127.0.0.1:5573',
			'--user', 'lbb',
			'--pass', PassWord,
			'--no-open-browser',
			'--config', self.RCLONE_CONFIG_FILE
		]

		print('Starting rclone gui')
		try:
			subprocess.Popen(Command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
		except:
			print('Error starting rclone gui')

if __name__ == "__main__":
	start_rclone_gui().run()
