// Loaded before the server-rendering bundle, whose port is fixed when it is built, so worktrees
// that test at the same time do not take each other's.
import http from 'node:http';
import { syncBuiltinESMExports } from 'node:module';

const { createServer } = http;

http.createServer = (...options) => {
    const server = createServer(...options);
    const listen = server.listen.bind(server);

    server.listen = (address, ...rest) =>
        listen(
            {
                ...address,
                host: '127.0.0.1',
                port: Number(process.env.SSR_TEST_PORT),
            },
            ...rest,
        );

    return server;
};

syncBuiltinESMExports();
