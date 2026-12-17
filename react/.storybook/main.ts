// Same singleton aliasing as webpack.config.js: without it the service layer
// resolves its own copy of react-query and its hooks cannot see the
// QueryClientProvider this project mounts.
import { moduleAliases } from "../webpack.helpers.js";

const config = {
  env: (config: any) => {
    let _env = { ...config };
    [
      "CMS_BASEURL",
      "WAYFINDER_BASEURL",
      "PUBLIZON_BASEURL",
      "FBS_BASEURL",
      "GRAPHQL_API_BASEURL",
      "COVERS_BASEURL",
      "USE_DEVELOPMENT_OPTIONS"
    ].forEach(key => {
      if (process.env[key] != null)
        _env[key] = process.env[key];
    });

    return _env;
  },

  stories: ["../src/**/*.stories.@(js|jsx|mjs|ts|tsx)"],

  addons: [
    "@storybook/addon-queryparams",
    "@storybook/addon-webpack5-compiler-babel"
  ],

  typescript: {
    check: true,
    checkOptions: {}
  },

  framework: {
    name: "@storybook/react-webpack5",
    options: {}
  },

  docs: {
    autodocs: "tag"
  },

  staticDirs: [{ from: "../public", to: "/modules/custom/eonext_translation/assets" }],

  webpackFinal: async (config: any) => {
    config.resolve = config.resolve ?? {};
    config.resolve.alias = {
      ...config.resolve.alias,
      ...moduleAliases,
      rolldown: false,
    };

    return config;
  }
};

export default config;
