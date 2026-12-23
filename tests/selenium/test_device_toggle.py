"""ON/OFF switch on the dashboard (FR-06, SCRUM-41)."""

import os

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

import ecosync_ui as ui

# A normal device from database/seed.sql. Any device that is not safety-critical works.
NORMAL_DEVICE = os.environ.get("ECOSYNC_TOGGLE_DEVICE", "Lights-301")
SAFETY_DEVICE = os.environ.get("ECOSYNC_SAFETY_DEVICE", "Server Rack")


def switch_and_check(driver, name, expected):
    """Clicks the switch once and checks the page and the server both show `expected`."""
    ui.click_switch(driver, name)
    ui.wait(driver).until(lambda d: ui.visible_message(d).startswith(f"{name} switched {expected}."))
    # dashboard.js reloads the zone cards after a change; wait for the new badge.
    ui.wait(driver).until(lambda d: ui.shown_state(d, name) == expected)
    assert ui.switch_checked(driver, name) is (expected == "ON")
    assert "error" not in driver.find_element(By.ID, "message").get_attribute("class").split()
    assert ui.server_state(driver, name) == expected


def test_owner_switches_normal_device_off_and_on(browser, base_url, owner):
    ui.log_in(browser, base_url, owner["email"], owner["password"])

    device = ui.server_device(browser, NORMAL_DEVICE)
    assert not device["safety_critical"], f"{NORMAL_DEVICE} must not be safety-critical for this test"
    if device["state"] not in ("ON", "OFF"):
        pytest.skip(f"{NORMAL_DEVICE} is {device['state']}; this test needs it ON or OFF")
    start = device["state"]
    other = "OFF" if start == "ON" else "ON"
    assert ui.shown_state(browser, NORMAL_DEVICE) == start

    try:
        switch_and_check(browser, NORMAL_DEVICE, other)

        # The new state survives a reload, so it came from the server, not only the page.
        browser.refresh()
        ui.wait_for_dashboard(browser)
        assert ui.shown_state(browser, NORMAL_DEVICE) == other

        switch_and_check(browser, NORMAL_DEVICE, start)
    finally:
        # Leave the device as it was if a check above failed half way.
        if ui.server_state(browser, NORMAL_DEVICE) != start:
            browser.refresh()
            ui.wait_for_dashboard(browser)
            ui.click_switch(browser, NORMAL_DEVICE)
            ui.wait(browser).until(lambda d: ui.server_state(d, NORMAL_DEVICE) == start)


def test_switching_off_a_safety_critical_device_asks_first(browser, base_url, owner):
    """SCRUM-134: the question says why the device stays on, and Cancel changes nothing."""
    ui.log_in(browser, base_url, owner["email"], owner["password"])
    device = ui.server_device(browser, SAFETY_DEVICE)
    assert device["safety_critical"], f"{SAFETY_DEVICE} must be safety-critical for this test"
    if device["state"] != "ON":
        pytest.skip(f"{SAFETY_DEVICE} is {device['state']}; this test needs it ON")

    ui.click_switch(browser, SAFETY_DEVICE)
    question = ui.wait(browser).until(EC.alert_is_present())
    assert "is safety-critical" in question.text
    question.dismiss()

    assert ui.visible_message(browser).startswith(f"{SAFETY_DEVICE} stays on.")
    assert ui.switch_checked(browser, SAFETY_DEVICE)
    assert ui.shown_state(browser, SAFETY_DEVICE) == "ON"
    assert ui.server_state(browser, SAFETY_DEVICE) == "ON"


def test_another_user_cannot_see_or_switch_the_building(new_browser, base_url, owner, user_account):
    """CR-002: a Space is private. The server refuses too, not only the page."""
    owner_browser = new_browser()
    ui.log_in(owner_browser, base_url, owner["email"], owner["password"])
    device = ui.server_device(owner_browser, NORMAL_DEVICE)

    browser = new_browser()
    ui.log_in(browser, base_url, user_account["email"], user_account["password"])
    assert browser.find_element(By.ID, "role").get_attribute("textContent").strip() == ui.ROLE_NAMES["USER"]
    assert not browser.find_elements(By.CSS_SELECTOR, "#zones li.device")

    status = ui.try_toggle(browser, device["id"], "OFF" if device["state"] == "ON" else "ON")
    assert status in (403, 404)
    assert ui.server_state(owner_browser, NORMAL_DEVICE) == device["state"]
