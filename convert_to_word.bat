@echo off
REM PowerShell script to convert HTML to Word document
REM This script uses Word COM objects to convert HTML to .docx format

powershell -command ^
"$html_file = 'TeleMedics_Academic_Submission.html'; " ^
"$word_file = 'TeleMedics_Academic_Submission.docx'; " ^
"if (Test-Path $html_file) { " ^
"  $word = New-Object -ComObject Word.Application; " ^
"  $word.Visible = $false; " ^
"  $doc = $word.Documents.Open((Get-Item $html_file).FullName, $false, $false, $false, 'utf-8'); " ^
"  $doc.SaveAs((Get-Item .).FullName + '\' + $word_file, 'wdFormatDocx'); " ^
"  $doc.Close(); " ^
"  $word.Quit(); " ^
"  Write-Host 'Word document created successfully: ' $word_file; " ^
" } else { " ^
"  Write-Host 'HTML file not found'; " ^
" }"

pause
