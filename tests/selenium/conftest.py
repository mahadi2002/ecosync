"""Shared setup for the EcoSync browser tests (SCRUM-41).

Settings come from environment variables, so nothing local is written into the tests:

  ECOSYNC_URL              where the app is served, default http://127.0.0.1:8000/
  ECOSYNC_EMAIL            Super Admin email, default the seeded superadmin@ecosync.local
  ECOSYNC_PASSWORD         Super Admin password, default the seeded EcoSync@2026
  ECOSYNC_OWNER_EMAIL      building operator (owner of the UIU Space), default the seeded uiu@ecosync.local
  ECOSYNC_OWNER_PASSWORD   its password, default the seeded EcoSync@2026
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


@pytest.fixture(scope="session")
def owner():
    """The UIU account: it owns the UIU Space, so it switches devices and edits rules (CR-002)."""
    return {
        "email": os.environ.get("ECOSYNC_OWNER_EMAIL", "uiu@ecosync.local"),
        "password": os.environ.get("ECOSYNC_OWNER_PASSWORD", "EcoSync@2026"),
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
        driver.set_window_size(1440, 900)
    elif browser == "chrome":
        options = webdriver.ChromeOptions()
        if headless:
            options.add_argument("--headless=new")
        options.add_argument("--window-size=1440,900")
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
def user_account(new_browser, base_url, super_admin):
    """An ACTIVE User with no Space, made through the UI, with a new email each run.

    Setup: sign up on signup.html, then the Super Admin approves it on users.html.
    Teardown: the Super Admin deactivates it again on users.html. The account row
    stays (the app has no delete), but it can no longer sign in.
    """
    suffix = uuid.uuid4().hex[:8]
    account = {
        "full_name": f"Selenium User {suffix}",
        "email": ui.unique_email(),
        "password": f"Us-{suffix}-Pass1",
    }

    driver = new_browser()
    message = ui.sign_up(driver, base_url, account["full_name"], account["email"], account["password"])
    assert message.startswith("Account created. You can sign in after the EcoSync team approves it."), message

    ui.log_in_as_manager(driver, base_url, super_admin["email"], super_admin["password"])
    ui.approve_user(driver, account["email"])
    assert ui.user_status(driver, account["email"]) == "Active"
    ui.log_out_from_header(driver)

    yield account

    cleanup = new_browser()
    ui.log_in_as_manager(cleanup, base_url, super_admin["email"], super_admin["password"])
    if ui.user_status(cleanup, account["email"]) == "Active":
        ui.press_user_action(cleanup, account["email"], "Deactivate")
