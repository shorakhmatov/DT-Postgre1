@echo off
echo Starting DT-PostgreSQL Development Server...
echo.
echo Make sure PostgreSQL and Redis are running before continuing.
echo.
echo Server will be available at: http://localhost:8000/client/
echo Press Ctrl+C to stop the server
echo.
php -S localhost:8000
pause
