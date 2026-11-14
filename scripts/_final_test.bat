@echo off
set MYSQL=D:\LenovoSoftstore\MariaDB\bin\mysql.exe
set DBDIR=D:\LenovoSoftstore\Xampp Projects\ivorypos\database
set LOGDIR=D:\LenovoSoftstore\Xampp Projects\ivorypos\scripts
echo -- final import test %date% %time% > "%LOGDIR%\_final_test.log"
"%MYSQL%" -h127.0.0.1 -uroot -e "DROP DATABASE IF EXISTS ivorypos_final_test; CREATE DATABASE ivorypos_final_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;" >> "%LOGDIR%\_final_test.log" 2>&1
echo IMPORT_EXIT=%ERRORLEVEL% >> "%LOGDIR%\_final_test.log" 2>&1
"%MYSQL%" -h127.0.0.1 -uroot ivorypos_final_test < "%DBDIR%\ivorypos_FINAL.sql" >> "%LOGDIR%\_final_test.log" 2>&1
echo LOAD_EXIT=%ERRORLEVEL% >> "%LOGDIR%\_final_test.log" 2>&1
"%MYSQL%" -h127.0.0.1 -uroot -e "SELECT COUNT(*) AS table_count FROM information_schema.tables WHERE table_schema='ivorypos_final_test';" >> "%LOGDIR%\_final_test.log" 2>&1
"%MYSQL%" -h127.0.0.1 -uroot -e "SHOW TABLES FROM ivorypos_final_test;" >> "%LOGDIR%\_final_test.log" 2>&1
"%MYSQL%" -h127.0.0.1 -uroot -e "SELECT COALESCE(SUM(total_amount),0) AS total, COUNT(*) AS cnt FROM ivorypos_final_test.invoices WHERE DATE(invoice_date)=CURDATE() AND status != 'cancelled'; SELECT COALESCE(SUM(balance_due),0) AS unpaid_total, COUNT(*) AS unpaid_cnt FROM ivorypos_final_test.invoices WHERE status IN ('unpaid','partial','overdue'); SELECT COUNT(*) AS debtors_cnt FROM ivorypos_final_test.debtors; SELECT COUNT(*) AS users_cnt FROM ivorypos_final_test.users;" >> "%LOGDIR%\_final_test.log" 2>&1
echo QUERY_EXIT=%ERRORLEVEL% >> "%LOGDIR%\_final_test.log" 2>&1
echo -- re-run import for idempotency >> "%LOGDIR%\_final_test.log" 2>&1
"%MYSQL%" -h127.0.0.1 -uroot ivorypos_final_test < "%DBDIR%\ivorypos_FINAL.sql" >> "%LOGDIR%\_final_test.log" 2>&1
echo RERUN_EXIT=%ERRORLEVEL% >> "%LOGDIR%\_final_test.log" 2>&1
echo DONE >> "%LOGDIR%\_final_test.log" 2>&1

