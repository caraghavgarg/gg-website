Income tax for ggassociates.in

The Income Tax Department's site refuses the website's hosting server, so this office PC reads the
Income-tax Acts and Rules (public law only, no client data) and sends them to the website.

SETUP.bat     once: asks for the key from the website, creates the scheduled job, sends the first copy
SEND-NOW.bat  send again now
REMOVE.bat    stop the job and delete the key
log.txt       what happened

The job looks every 10 minutes while someone is signed in to Windows. It sends after 2:50 PM each day,
or when "Sync now" is pressed on the website. The key is kept in your own Windows profile (%APPDATA%\GG-Law-Sync), not in this folder. Do not share it.
