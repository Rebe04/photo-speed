SELECT 'CREATE DATABASE photo_speed_testing'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'photo_speed_testing')\gexec
