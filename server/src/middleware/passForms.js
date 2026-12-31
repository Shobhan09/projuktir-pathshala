import http from 'node:http';
import https from 'node:https';
import { config } from '../config/env.js';

const WAIT = 5 * 60 * 1000; // a big video takes time
const ONLY_HERE = ['connection', 'keep-alive', 'transfer-encoding', 'upgrade']; // not for the next server

/* Forms with files (a course with pictures and videos) go straight to the dashboard, piece by piece.
   Next.js hands over all other pages of the dashboard, but it keeps what is sent in memory and cuts it off
   after 10 MB: the teacher then saw "An unexpected error occurred".

   Only for addresses that are not ours (app.js). The pages of the website itself never get files. */
export function passForms(request, response, next) {
    const isForm = /^multipart\/form-data/i.test(request.headers['content-type'] || '');
    if (!isForm || !config.eduexUrl) return next();

    const target = new URL(config.eduexUrl);
    const headers = { ...request.headers, host: target.host, 'x-forwarded-host': request.headers.host || '' };
    for (const name of ONLY_HERE) delete headers[name];
    // Without a length it is sent in pieces
    if (!headers['content-length']) headers['transfer-encoding'] = 'chunked';

    const passed = (target.protocol === 'https:' ? https : http).request({
        protocol: target.protocol,
        hostname: target.hostname,
        port: target.port,
        method: request.method,
        path: request.originalUrl, // only the address, the server is always ours
        headers,
        timeout: WAIT,
    });

    passed.on('response', (answer) => {
        response.status(answer.statusCode);
        for (const [name, value] of Object.entries(answer.headers)) {
            if (!ONLY_HERE.includes(name)) response.setHeader(name, value);
        }
        answer.on('error', () => response.destroy());
        answer.pipe(response);
    });
    passed.on('timeout', () => passed.destroy(new Error('no answer')));
    passed.on('error', (error) => {
        if (response.destroyed) return; // the visitor left
        console.error(`The dashboard did not take ${request.method} ${request.path}: ${error.message}`);
        if (response.headersSent) return response.destroy();
        request.resume();
        response
            .status(502)
            .json({ message: 'The files could not be sent. Please try again, or choose smaller files.' });
    });
    response.on('close', () => passed.destroy());
    request.pipe(passed);
}
