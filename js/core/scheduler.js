import { handleError } from './errors.js';

const jobs = new Set();
const maxRunsPerFlush = 100;
let currentFlush = null;

export function queueJob(job) {
    if (typeof job !== 'function') {
        throw new TypeError('Scheduled jobs must be functions.');
    }

    jobs.add(job);
    if (currentFlush === null) {
        currentFlush = Promise.resolve().then(flushJobs);
    }

    return currentFlush;
}

export function nextTick(callback) {
    const pending = currentFlush ?? Promise.resolve();
    return typeof callback === 'function' ? pending.then(callback) : pending;
}

function flushJobs() {
    const runCounts = new Map();

    try {
        while (jobs.size > 0) {
            const batch = [...jobs];
            jobs.clear();

            for (const job of batch) {
                const runs = (runCounts.get(job) ?? 0) + 1;
                runCounts.set(job, runs);
                if (runs > maxRunsPerFlush) {
                    handleError(new Error('A reactive job exceeded the per-flush recursion limit.'), {
                        source: 'scheduler',
                    });
                    continue;
                }

                try {
                    job();
                } catch (error) {
                    handleError(error, { source: 'scheduler' });
                }
            }
        }
    } finally {
        currentFlush = null;
        if (jobs.size > 0) {
            currentFlush = Promise.resolve().then(flushJobs);
        }
    }
}
