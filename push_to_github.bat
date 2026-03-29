@echo off
REM push_to_github.bat
REM Usage: run from project root after ensuring git is installed and remote is configured.

cd /d "%~dp0"

echo Checking for git...
where git >nul 2>&1
if errorlevel 1 (
  echo ERROR: Git is not installed or not in PATH. Install Git before running this script.
  pause
  exit /b 1
)

echo Using repository path: %CD%

REM Check for existing repository
git rev-parse --is-inside-work-tree >nul 2>&1
if errorlevel 1 (
  echo No git repository found. Initializing...
  git init
)

echo Verifying remote origin...
setlocal enabledelayedexpansion
for /f "delims=" %%R in ('git remote get-url origin 2^>nul') do set ORIGIN=%%R
if not defined ORIGIN (
  echo No remote origin configured. Add remote manually with:
  echo   git remote add origin https://github.com/<your-user>/<your-repo>.git
  echo   or git remote add origin git@github.com:<your-user>/<your-repo>.git
  pause
  exit /b 1
)
echo Remote origin is !ORIGIN!
endlocal

REM Security check: avoid accidentally adding sensitive files configured in .gitignore
if exist .gitignore (
  echo .gitignore exists and is being honored by git.
) else (
  echo WARNING: .gitignore is missing, ensure no sensitive files are committed.
)

echo Staging changes...
git add --all

echo Creating commit...
set COMMIT_MSG=%~1










pauseecho Done. Verify on GitHub that the push succeeded.git push -u origin %BRANCH%for /f "tokens=2" %%b in ('git rev-parse --abbrev-ref HEAD') do set BRANCH=%%becho Pushing branch to origin...)  echo No changes to commit.git commit -m "%COMMIT_MSG%" 2>nul || (nif "%COMMIT_MSG%"=="" set COMMIT_MSG=Auto commit via push_to_github.bat