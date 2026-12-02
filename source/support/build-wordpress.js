// Build the WordPress application against the React scripts registered by core.
process.env.BABEL_ENV = 'production';
process.env.NODE_ENV = 'production';
process.env.GENERATE_SOURCEMAP = 'false';

const webpack = require('webpack');
const config = require('react-scripts/config/webpack.config')('production');

config.output.publicPath = 'auto';
config.externals = {
  react: 'React',
  'react-dom': 'ReactDOM',
  'react-dom/client': 'ReactDOM',
  'react/jsx-runtime': 'ReactJSXRuntime',
};

webpack(config, (error, stats) => {
  if (error) {
    console.error(error);
    process.exitCode = 1;
    return;
  }
  console.log(stats.toString({ all: false, assets: true, errors: true, warnings: true }));
  if (stats.hasErrors()) {
    process.exitCode = 1;
  }
});
