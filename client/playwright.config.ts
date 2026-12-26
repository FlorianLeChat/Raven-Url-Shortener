import { BUILD_ENV } from "./tests/e2e/environment.js";
import { devices, defineConfig, type PlaywrightTestConfig } from "@playwright/test";

/**
 * Port of the preview server the suite builds and starts. It differs from the default `vite preview` port, and the suite
 * never reuses a running server: a preview started earlier keeps the file list of an older build and answers
 * 404 for the new chunks, so the page never hydrates. The build receives `BUILD_ENV`, so every run, local or in the
 * CI, tests the same site.
 *
 * @author Claude
 */
const port = process.env.PORT ?? 4317;
const baseURL = `http://localhost:${ port }`;

export default defineConfig( {
    use: {
        trace: "on-all-retries",
        video: "on-first-retry",
        locale: "en-GB",
        timezoneId: "UTC",
        baseURL,
        headless: true,
        screenshot: "only-on-failure"
    },
    expect: { timeout: 10000 },
    workers: 1,
    retries: process.env.CI ? 2 : 0,
    testDir: "tests/e2e",
    reporter: process.env.CI ? [ [ "list" ], [ "junit", { outputFile: "playwright-report.xml" } ] ] : "html",
    outputDir: "test-results/",
    webServer: {
        env: BUILD_ENV,
        port,
        command: `vite build && vite preview --port ${ port } --strictPort`,
        reuseExistingServer: false
    },
    projects: [
        {
            name: "chromium",
            use: { ...devices[ "Desktop Chrome" ] }
        },
        {
            name: "firefox",
            use: { ...devices[ "Desktop Firefox" ] }
        },
        {
            name: "webkit",
            use: { ...devices[ "Desktop Safari" ] }
        },
        {
            name: "Mobile Chrome",
            use: { ...devices[ "Pixel 5" ] }
        },
        {
            name: "Mobile Safari",
            use: { ...devices[ "iPhone 12" ] }
        }
    ]
} as PlaywrightTestConfig );
