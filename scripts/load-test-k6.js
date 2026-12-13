import http from 'k6/http';
import { check, sleep } from 'k6';

// ISO 9001 / 22301 Hospital Peak-Hour Load Test (50-500 VU simulation)
// Run: k6 run -e BASE_URL=http://127.0.0.1:8000 scripts/load-test-k6.js

export const options = {
  stages: [
    { duration: '30s', target: 50 },
    { duration: '1m', target: 250 },
    { duration: '30s', target: 500 },
    { duration: '30s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<500'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

export default function () {
  const health = http.get(`${BASE_URL}/health/ready`);
  check(health, { 'health/ready 200': (r) => r.status === 200 });

  const portal = http.get(`${BASE_URL}/`);
  check(portal, { 'portal / 200': (r) => r.status === 200 });

  const bookingPage = http.get(`${BASE_URL}/booking`);
  check(bookingPage, { 'booking /booking 200': (r) => r.status === 200 });

  const display = http.get(`${BASE_URL}/api/apm-api/display-state`);
  check(display, { 'display-state 200': (r) => r.status === 200 });

  sleep(1);
}
