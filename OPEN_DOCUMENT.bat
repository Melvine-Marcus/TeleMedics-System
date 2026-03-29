@echo off
REM Quick Document Access Script
REM Opens the academic submission document in default browser

echo.
echo =====================================
echo TeleMedics Academic Document
echo =====================================
echo.
echo Student: Makokha N Melvine
echo Registration: BBITC01/0367/2020
echo University: The Co-operative University of Kenya
echo.
echo Opening document in browser...
echo.

REM Get the full path
for %%A in (.) do set "folder=%%~fA"

REM Open the HTML file in default browser
start "" "TeleMedics_Academic_Submission.html"

echo.
echo Document opened. You can now:
echo.
echo 1. To SAVE as Word (.docx):
echo    - Press Ctrl+S in your browser, or
echo    - Press Ctrl+P, select "Save as PDF", or
echo    - Open in Word (File > Open > Select HTML file)
echo.
echo 2. For printing:
echo    - Press Ctrl+P to open print dialog
echo    - Verify margins are 40mm top/left, 25mm right/bottom
echo    - Font should be Times New Roman, 12pt
echo.
echo 3. Document location:
echo    %folder%
echo.
pause
