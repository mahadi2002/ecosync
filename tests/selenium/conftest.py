"""Shared setup for the EcoSync browser tests (SCRUM-41).

Settings come from environment variables, so nothing local is written into the tests:

  ECOSYNC_URL              where the app is served, default http://127.0.0.1:8000/
  ECOSYNC_EMAIL            Super Admin email, default the seeded superadmin@ecosync.local
  ECOSYNC_PASSWORD         Super Admin password, default the seeded EcoSync@2026
  ECOSYNC_BROWSER          chrome (default) or firefox
  ECOSYNC_BROWSER_BINARY   path to the browser, when it is not where Selenium looks
  ECOSYNC_HEADLESS         1 (default) runs without a window, 0 shows the browser
  ECOSYNC_TIMEOUT          seconds to wait for the page, default 10
"""

import os
import uuid

import pytest
from selenium import webdriver

import ecosync_ui as ui


def _flag(name, default):
    return os.environ.get(name, default).strip().lower() not in ("0", "false", "no", "")


@pytest.fixture(scope="session")
def base_url():
    url = os.environ.get("ECOSYNC_URL", "http://127.0.0.1:8000/")
    return url if url.endswith("/") else url + "/"


@pytest.fixture(scope="session")
def super_admin():
    return {
        "email": os.environ.get("ECOSYNC_EMAIL", "superadmin@ecosync.local"),
        "password": os.environ.get("ECOSYNC_PASSWORD", "EcoSync@2026"),
    }


def _new_driver():
    browser = os.environ.get("ECOSYNC_BROWSER", "chrome").strip().lower()
    headless = _flag("ECOSYNC_HEADLESS", "1")
    binary = os.environ.get("ECOSYNC_BROWSER_BINARY", "").strip()

    if browser == "firefox":
        options = webdriver.FirefoxOptions()
        if headless:
            options.add_argument("-headless")
        if binary:
            options.binary_location = binary
        driver = webdriver.Firefox(options=options)
        driver.set_window_size(1280, 900)
    elif browser == "chrome":
        options = webdriver.ChromeOptions()
        if headless:
            options.add_argument("--headless=new")
        options.add_argument("--window-size=1280,900")
        # Needed in containers and CI runners; harmless on a laptop.
        options.add_argument("--no-sandbox")
        options.add_argument("--disable-dev-shm-usage")
        if binary:
            options.binary_location = binary
        driver = webdriver.Chrome(options=options)
    else:
        raise pytest.UsageError(f"ECOSYNC_BROWSER must be chrome or firefox, not {browser!r}")

    driver.set_script_timeout(ui.TIMEOUT)
    return driver


@pytest.fixture
def new_browser():
    """Opens a fresh browser (its own cookies, so its own session). Closed after the test."""
    drivers = []

    def make():
        driver = _new_driver()
        drivers.append(driver)
        return driver

    yield make
    for driver in drivers:
        driver.quit()


@pytest.fixture
def browser(new_browser):
    return new_browser()


@pytest.fixture
def operator_account(new_browser, base_url, super_admin):
    """An ACTIVE Admin/Operator made through the UI, with a new email each run.

    Setup: sign up on signup.html, then the Super Admin approves it on users.html.
    Teardown: the Super Admin deactivates it again on users.html. The account row
    stays (the app has no delete), but it can no longer log in.
    """
    suffix = uuid.uuid4().hex[:8]
    account = {
        "full_name": f"Selenium Operator {suffix}",
        "email": ui.unique_email(),
        "password": f"Op-{suffix}-Pass1",
    }

    driver = new_browser()
    message = ui.sign_up(driver, base_url, account["full_name"], account["email"], account["password"])
    assert message == "Account created. You can log in after a Super Admin approves it.", message

    ui.log_in(driver, base_url, super_admin["email"], super_admin["password"])
    ui.open_users(driver, base_url)
    assert ui.user_status(driver, account["email"]) == "Pending"
    ui.press_user_action(driver, account["email"], "Approve")
    assert ui.user_status(driver, account["email"]) == "Active"
    ui.log_out_from_header(driver)

    yield account

    cleanup = new_browser()
    ui.log_in(cleanup, base_url, super_admin["email"], super_admin["password"])
    ui.open_users(cleanup, base_url)
    if ui.user_status(cleanup, account["email"]) == "Active":
        ui.press_user_action(cleanup, account["email"], "Deactivate")
