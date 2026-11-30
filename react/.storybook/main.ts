// Same singleton aliasing as webpack.config.js: without it the service layer
// resolves its own copy of react-query and its hooks cannot see the
// QueryClientProvider this project mounts.
import type { StorybookConfig } from "@storybook/react-webpack5";

const { moduleAliases } = require("../webpack.helpers");

<<<<<<< HEAD
const config = {
  env: (config) => {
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
=======
const config: StorybookConfig = {
>>>>>>> 2026.48.0
  stories: ["../src/**/*.stories.@(js|jsx|mjs|ts|tsx)"],

  addons: [
    "@storybook/addon-essentials",
    "@storybook/addon-queryparams",
    "@storybook/addon-webpack5-compiler-babel"
  ],

  typescript: {
    check: true,
    checkOptions: {},
    reactDocgen: "react-docgen-typescript",
    reactDocgenTypescriptOptions: {
      shouldExtractLiteralValuesFromEnum: true,
      propFilter: (prop) =>
        prop.parent ? !/node_modules/.test(prop.parent.fileName) : true
    }
  },

  framework: {
    name: "@storybook/react-webpack5",
    options: {}
  },

  docs: {
    autodocs: "tag"
  },

  staticDirs: [{ from: "../public", to: "/modules/custom/eonext_translation/assets" }],
  
  webpackFinal: async (config) => {
    config.resolve = config.resolve ?? {};
    config.resolve.alias = {
      ...config.resolve.alias,
      ...moduleAliases
    };
    return config;
  }
};

export default config;
