---
title: "The users dormant flag is inverted: 1 means active, 0 means dormant"
author: Byunjongwon
date: 2026-12-25
branch: feature/demo-docker
cost: { minutes: 52, tokens: 956455 }
id: l-6c62160a
scope: repo
status: active
src: agent
touches:
  - app/Commands/DemoAccountCommand.php
  - app/Database/Seeds/DemoExtraSeeder.php
  - tests/feature/DemoAccountTest.php
  - ".dockerignore"
  - docker/Dockerfile
  - docker/apache.conf
  - docker/compose.demo.yml
  - docker/php.ini
  - docker/ports.conf
  - app/Commands/DemoSanitizeCommand.php
---

## Decided
The demo account command sets the flag to 1 so issued accounts show as active.

## Watch out
The dormant flag on users is inverted: 1 means active, 0 means dormant. Reading it by its name shows a healthy account as dormant in the user list. It is separate from the login block, which is the active flag.

In the code: users.is_dormant (UserModel), users.is_active, app/Commands/DemoAccountCommand.php
