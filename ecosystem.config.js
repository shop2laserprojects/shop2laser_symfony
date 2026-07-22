module.exports = {
    apps: [{
        name: 'text-to-svg-server',
        script: './scripts/text-to-svg-server.js',
        cwd: '/var/www/shop2laser/current', // An den eigenen Installationspfad anpassen
        instances: 1,
        autorestart: true,
        watch: false,
        max_memory_restart: '1024M',
        env: {
            NODE_ENV: 'production',
            PORT: 3000
        },
        error_file: './logs/text-svg-error.log',
        out_file: './logs/text-svg-out.log',
        log_file: './logs/text-svg-combined.log',
        time: true
    }]
};
