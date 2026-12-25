-- Runs once, when the database volume is first created.
CREATE DATABASE nordstreet_test;
GRANT ALL ON nordstreet_test.* TO 'symfony'@'%';
