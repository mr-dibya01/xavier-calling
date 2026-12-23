import { spawn } from "child_process";
import { existsSync, mkdirSync, writeFileSync } from "fs";
import path from "path";

const dataDir = path.resolve("data/mysql");
const mysqld = "C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqld.exe";
const mysql = "C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysql.exe";
const port = 3307;

mkdirSync(dataDir, { recursive: true });

function run(bin, args, input = "") {
  return new Promise((resolve, reject) => {
    const child = spawn(bin, args, { stdio: ["pipe", "pipe", "pipe"] });
    let out = "";
    let err = "";
    child.stdout.on("data", (chunk) => {
      out += chunk;
    });
    child.stderr.on("data", (chunk) => {
      err += chunk;
    });
    child.on("exit", (code) => {
      if (code === 0) resolve(out);
      else reject(new Error(err || out || `exit ${code}`));
    });
    if (input) child.stdin.end(input);
    else child.stdin.end();
  });
}

async function main() {
  if (!existsSync(mysqld)) throw new Error("MySQL Server 8.0 mysqld.exe was not found.");
  const initialized = existsSync(path.join(dataDir, "mysql"));
  if (!initialized) {
    await run(mysqld, [`--datadir=${dataDir}`, "--initialize-insecure"]);
    writeFileSync(path.join(dataDir, "my.cnf"), [
      "[mysqld]",
      `datadir=${dataDir.replaceAll("\\", "/")}`,
      `port=${port}`,
      "bind-address=127.0.0.1",
      "mysqlx=0",
      "default-authentication-plugin=mysql_native_password",
      "",
    ].join("\n"));
  }
  const server = spawn(mysqld, [
    `--datadir=${dataDir}`,
    `--port=${port}`,
    "--bind-address=127.0.0.1",
    "--mysqlx=0",
    "--console",
  ], { stdio: ["ignore", "pipe", "pipe"] });
  server.stdout.on("data", (chunk) => process.stdout.write(chunk));
  server.stderr.on("data", (chunk) => process.stderr.write(chunk));
  await new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error("MySQL did not become ready.")), 40000);
    const onData = (chunk) => {
      if (String(chunk).includes("ready for connections")) {
        clearTimeout(timer);
        resolve(null);
      }
    };
    server.stdout.on("data", onData);
    server.stderr.on("data", onData);
    server.on("exit", (code) => {
      clearTimeout(timer);
      reject(new Error(`mysqld exited ${code}`));
    });
  });
  await run(mysql, ["-u", "root", "-h", "127.0.0.1", "-P", String(port)], `
    CREATE DATABASE IF NOT EXISTS aicalling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE USER IF NOT EXISTS 'aicalling'@'127.0.0.1' IDENTIFIED BY 'aicalling';
    GRANT ALL PRIVILEGES ON aicalling.* TO 'aicalling'@'127.0.0.1';
    FLUSH PRIVILEGES;
  `);
  console.log(`MySQL is listening on 127.0.0.1:${port} database aicalling`);
  await new Promise(() => {});
}

main().catch((error) => {
  console.error(error instanceof Error ? error.message : error);
  process.exit(1);
});
