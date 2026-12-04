import { spawnSync } from "node:child_process";
import { createRequire } from "node:module";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const require = createRequire(import.meta.url);
const nextBin = require.resolve("next/dist/bin/next");
const frontendRoot = resolve(dirname(fileURLToPath(import.meta.url)), "..");

// Cap Rust/libuv thread pools so Next.js 16 builds cleanly inside Hostinger's
// 64-core host / CloudLinux LVE process limits without hitting EAGAIN or hangs.
const env = {
  ...process.env,
  NEXT_TELEMETRY_DISABLED: process.env.NEXT_TELEMETRY_DISABLED ?? "1",
  RAYON_NUM_THREADS: process.env.RAYON_NUM_THREADS ?? "1",
  TOKIO_WORKER_THREADS: process.env.TOKIO_WORKER_THREADS ?? "1",
  UV_THREADPOOL_SIZE: process.env.UV_THREADPOOL_SIZE ?? "2",
  GOMAXPROCS: process.env.GOMAXPROCS ?? "1",
};

const result = spawnSync(process.execPath, [nextBin, "build", "--webpack"], {
  cwd: frontendRoot,
  env,
  stdio: "inherit",
});

if (result.error) {
  console.error(result.error);
  process.exit(1);
}

process.exit(result.status ?? 1);
