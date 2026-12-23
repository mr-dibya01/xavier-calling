import { createRequire } from "module";
import { mkdirSync } from "fs";
import path from "path";

const require = createRequire(import.meta.url);
const embedded = require("embedded-postgres");
const EmbeddedPostgres = embedded.default || embedded;

const dataDir = path.resolve("data/pg");
mkdirSync(dataDir, { recursive: true });

const postgres = new EmbeddedPostgres({
  databaseDir: dataDir,
  user: "postgres",
  password: "postgres",
  port: 5434,
  persistent: true,
  initdbFlags: ["--encoding=UTF8", "--locale=C"],
});

async function main() {
  try {
    await postgres.initialise();
  } catch (error) {
    const message = error instanceof Error ? error.message : String(error);
    if (!/already|exists/i.test(message)) throw error;
  }
  await postgres.start();
  try {
    await postgres.createDatabase("aicalling");
  } catch (error) {
    const message = error instanceof Error ? error.message : String(error);
    if (!/already|exists/i.test(message)) throw error;
  }
  console.log("Postgres is listening on 127.0.0.1:5433 database aicalling");
  await new Promise(() => {});
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
