import { readFileSync, writeFileSync } from "fs";

const mysqlUrl = "mysql://aicalling:aicalling@127.0.0.1:3307/aicalling";

function replaceLine(file, test, next) {
  const text = readFileSync(file, "utf8");
  const lines = text.split(/\r?\n/);
  let found = false;
  const updated = lines.map((line) => {
    if (test(line)) {
      found = true;
      return next(line);
    }
    return line;
  });
  if (!found) updated.unshift(next(""));
  writeFileSync(file, updated.join("\n"));
}

replaceLine(".env", (line) => line.startsWith("DATABASE_URL="), () => `DATABASE_URL=${mysqlUrl}`);
replaceLine("desk/.env", (line) => line.startsWith("DB_CONNECTION="), () => "DB_CONNECTION=mysql");
replaceLine("desk/.env", (line) => line.startsWith("DB_PORT="), () => "DB_PORT=3307");
replaceLine("desk/.env", (line) => line.startsWith("DB_USERNAME="), () => "DB_USERNAME=aicalling");
replaceLine("desk/.env", (line) => line.startsWith("DB_PASSWORD="), () => "DB_PASSWORD=aicalling");
replaceLine("desk/.env", (line) => line.startsWith("DB_DATABASE="), () => "DB_DATABASE=aicalling");
console.log("ENV_POINTED_TO_MYSQL");
