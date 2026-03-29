# PowerShell Script to Convert HTML to Word Document
# TeleMedics Academic Submission Document

$htmlFile = "TeleMedics_Academic_Submission.html"
$wordFile = "TeleMedics_Academic_Submission.docx"

# Check if HTML file exists
if (-Not (Test-Path $htmlFile)) {
    Write-Host "Error: HTML file not found ($htmlFile)" -ForegroundColor Red
    exit 1
}

try {
    Write-Host "Converting HTML to Word document..." -ForegroundColor Green
    
    # Create Word COM object
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false
    $word.DisplayAlerts = "wdAlertsNone"
    
    # Get full path of HTML file
    $htmlPath = (Get-Item $htmlFile).FullName
    
    # Open HTML file in Word
    $doc = $word.Documents.Open($htmlPath, $false, $false, $false, 'utf-8')
    
    # Wait a moment for document to load
    Start-Sleep -Milliseconds 500
    
    # Save as Word document (.docx)
    $doc.SaveAs($wordFile, 12)  # 12 = wdFormatDocx
    
    # Close document and Word application
    $doc.Close()
    $word.Quit()
    
    # Force cleanup
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($word) | Out-Null
    
    Write-Host "`n========================================" -ForegroundColor Green
    Write-Host "Document Conversion Successful!" -ForegroundColor Green
    Write-Host "========================================" -ForegroundColor Green
    Write-Host "`nFiles created:" -ForegroundColor Cyan
    Write-Host "  1. TeleMedics_Academic_Submission.html (Web format - 200KB)" -ForegroundColor White
    Write-Host "  2. TeleMedics_Academic_Submission.docx (Word format - for printing/editing)" -ForegroundColor White
    Write-Host "`nLocation: $(Get-Location)" -ForegroundColor Cyan
    Write-Host "`nDocument Contents:" -ForegroundColor Cyan
    Write-Host "  - Cover Page with Student Details" -ForegroundColor White
    Write-Host "  - Declaration & Dedication Pages" -ForegroundColor White
    Write-Host "  - Table of Contents" -ForegroundColor White
    Write-Host "  - Chapter 1: Introduction (Full project overview)" -ForegroundColor White
    Write-Host "  - Chapter 2: Literature Review (Comparative analysis)" -ForegroundColor White
    Write-Host "  - Chapter 3: System Design & Methodology" -ForegroundColor White
    Write-Host "  - Chapter 4: Implementation & Code Listings" -ForegroundColor White
    Write-Host "  - Chapter 5: Deployment & User Manual" -ForegroundColor White
    Write-Host "  - Chapter 6: Conclusion & Recommendations" -ForegroundColor White
    Write-Host "  - APA References (17+ sources)" -ForegroundColor White
    Write-Host "  - Appendices A-D (ERD, Flowcharts, Data Dictionary, Code)" -ForegroundColor White
    Write-Host "`nFormatting Applied:" -ForegroundColor Cyan
    Write-Host "  - Font: Times New Roman, 12pt" -ForegroundColor White
    Write-Host "  - Line Spacing: 1.5" -ForegroundColor White
    Write-Host "  - Margins: Top/Left 40mm, Right/Bottom 25mm" -ForegroundColor White
    Write-Host "  - Page breaks between chapters" -ForegroundColor White
    Write-Host "  - Professional academic formatting" -ForegroundColor White
    
} catch {
    Write-Host "Error during conversion: $_" -ForegroundColor Red
    exit 1
}
