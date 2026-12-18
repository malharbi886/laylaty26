/**
 * Simple in-memory token-bucket rate limiter, keyed by client IP + route.
 * Per-process only: behind several instances use a shared limiter at the
 * gateway as well. The IP is the direct socket peer; forwarding headers are
 * NOT trusted here.
 */
import type { IncomingMessage } from "node:http";

export type RateLimitOptions = Readonly<{
  /** Burst size (max tokens per bucket). */
  capacity?: number;
  /** Tokens added per second. */
  refillPerSecond?: number;
  /** Upper bound on tracked buckets to keep memory bounded. */
  maxBuckets?: number;
  clock?: () => number;
}>;

type Bucket = { tokens: number; updated: number };

export class TokenBucketRateLimiter {
  private readonly buckets = new Map<string, Bucket>();
  private readonly capacity: number;
  private readonly refillPerMs: number;
  private readonly maxBuckets: number;
  private readonly clock: () => number;

  constructor(options: RateLimitOptions = {}) {
    this.capacity = options.capacity ?? 30;
    this.refillPerMs = (options.refillPerSecond ?? 1) / 1000;
    this.maxBuckets = options.maxBuckets ?? 10_000;
    this.clock = options.clock ?? (() => Date.now());
    if (!(this.capacity >= 1) || !(this.refillPerMs > 0) || !(this.maxBuckets >= 1)) {
      throw new TypeError("Invalid rate limit options");
    }
  }

  /** Returns 0 when allowed, otherwise the seconds to wait before retrying. */
  take(key: string): number {
    const now = this.clock();
    let bucket = this.buckets.get(key);
    if (bucket) {
      bucket.tokens = Math.min(this.capacity, bucket.tokens + (now - bucket.updated) * this.refillPerMs);
      bucket.updated = now;
      this.buckets.delete(key); // re-insert to keep Map order = least recently used first
    } else {
      bucket = { tokens: this.capacity, updated: now };
      while (this.buckets.size >= this.maxBuckets) {
        const oldest = this.buckets.keys().next().value;
        if (oldest === undefined) break;
        this.buckets.delete(oldest);
      }
    }
    this.buckets.set(key, bucket);
    if (bucket.tokens >= 1) {
      bucket.tokens -= 1;
      return 0;
    }
    return Math.max(1, Math.ceil((1 - bucket.tokens) / this.refillPerMs / 1000));
  }
}

/** Route key with variable path segments collapsed, so IDs cannot spread buckets. */
export function rateLimitKey(req: IncomingMessage, pathname: string): string {
  const ip = req.socket.remoteAddress ?? "unknown";
  const route = pathname.replace(/^(\/v1\/laylaty\/connections\/)[^/]+$/, "$1:id").slice(0, 128);
  return `${ip}|${req.method ?? "?"} ${route}`;
}
