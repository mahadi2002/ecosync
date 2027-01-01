"""Small page helpers for the EcoSync browser tests.

Every helper looks elements up again instead of keeping them, because the
dashboard rebuilds the zone cards after each toggle and old elements go stale.
"""

import os
import uuid
from urllib.parse import urljoin

from selenium.common.exceptions import StaleElementReferenceException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

TIMEOUT = float(os.environ.get("ECOSYNC_TIMEOUT", "10"))

ROLE_NAMES = {"SUPER_ADMIN": "Super Admin", "ADMIN": "Admin", "USER": "User"}
LOGIN_REFUSAL = "Invalid email or password"


def wait(driver, timeout=TIMEOUT):
    return WebDriverWait(driver, timeout, ignored_exceptions=(StaleElementReferenceException,))


def page_url(base_url, page):
    return urljoin(base_url, page)


def unique_email(prefix="selenium.op"):
    return f"{prefix}.{uuid.uuid4().hex[:12]}@example.test"


# ---------- login.html ----------

def open_login(driver, base_url):
    driver.get(page_url(base_url, "login.html"))
    # login.js shows the form only after it has asked the server who is logged in.
    wait(driver).until(EC.visibility_of_element_located((By.ID, "login-form")))


def submit_login(driver, email, password):
    email_box = driver.find_element(By.ID, "email")
    email_box.clear()
    email_box.send_keys(email)
    password_box = driver.find_element(By.ID, "password")
    password_box.clear()
    password_box.send_keys(password)
    driver.find_element(By.CSS_SELECTOR, "#login-form button[type=submit]").click()


def visible_message(driver):
    """Text of the page's #message line once it is shown."""
    wait(driver).until(lambda d: d.find_element(By.ID, "message").is_displayed()
                       and d.find_element(By.ID, "message").text.strip() != "")
    return driver.find_element(By.ID, "message").text.strip()


def log_in(driver, base_url, email, password):
    """Signs a User in through the form and waits for the dashboard to show who it is.

    SCRUM-112: the first sign-in of an account with no place of its own opens the set-up
    wizard (setup.html); this helper presses "Skip for now" there to reach the dashboard.
    """
    open_login(driver, base_url)
    submit_login(driver, email, password)
    wait(driver).until(lambda d: "dashboard.html" in d.current_url or "setup.html" in d.current_url)
    if "setup.html" in driver.current_url:
        wait(driver).until(EC.element_to_be_clickable((By.ID, "skip"))).click()
    wait_for_dashboard(driver)


def log_in_as_manager(driver, base_url, email, password):
    """Signs a Super Admin or an Admin in: they land on the account panel, not the dashboard (CR-002)."""
    open_login(driver, base_url)
    submit_login(driver, email, password)
    wait_for_users(driver)


def wait_for_dashboard(driver):
    wait(driver).until(EC.url_contains("dashboard.html"))
    wait(driver).until(lambda d: d.find_element(By.ID, "role").get_attribute("textContent").strip() != "")
    # "Updated at" is written after GET api/dashboard.php, also for a User with no rooms.
    wait(driver).until(lambda d: d.find_element(By.ID, "updated").text.strip() != "")


def log_out_from_header(driver):
    """Uses Sign out in the profile card that the dashboard and users pages share."""
    driver.find_element(By.ID, "profile").click()
    driver.find_element(By.ID, "logout").click()
    wait(driver).until(EC.url_contains("login.html"))
    wait(driver).until(EC.visibility_of_element_located((By.ID, "login-form")))


# ---------- dashboard.html ----------

def _xpath_literal(text):
    if "'" not in text:
        return f"'{text}'"
    if '"' not in text:
        return f'"{text}"'
    parts = text.split("'")
    return "concat(" + ", \"'\", ".join(f"'{part}'" for part in parts) + ")"


def device_row(driver, name):
    xpath = ("//section[@id='zones']//li[contains(concat(' ', normalize-space(@class), ' '), ' device ')]"
             f"[.//span[contains(@class, 'device-name') and normalize-space(.)={_xpath_literal(name)}]]")
    return wait(driver).until(EC.presence_of_element_located((By.XPATH, xpath)))


def shown_state(driver, name):
    """The ON/OFF badge text the dashboard shows for a device."""
    row = device_row(driver, name)
    return row.find_element(By.XPATH, ".//span[contains(@class, 'state-')]").text.strip()


def switch_checked(driver, name):
    return device_row(driver, name).find_element(By.CSS_SELECTOR, "input[role=switch]").is_selected()


def switch_enabled(driver, name):
    return device_row(driver, name).find_element(By.CSS_SELECTOR, "input[role=switch]").is_enabled()


def click_switch(driver, name):
    """Clicks the device's ON/OFF switch the way a person does.

    The checkbox itself is transparent (opacity 0) on top of the drawn slider,
    so the click goes to its label, which toggles the checkbox.
    """
    row = device_row(driver, name)
    switch = row.find_element(By.CSS_SELECTOR, "label.switch")
    driver.execute_script("arguments[0].scrollIntoView({block: 'center'});", switch)
    wait(driver).until(lambda d: switch_enabled(d, name))
    device_row(driver, name).find_element(By.CSS_SELECTOR, "label.switch").click()


def server_device(driver, name):
    """Asks the server again (GET api/dashboard.php in this browser's session) for one device."""
    result = driver.execute_async_script(
        """
        const name = arguments[0];
        const done = arguments[arguments.length - 1];
        fetch('api/dashboard.php', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then((response) => response.json())
          .then((body) => {
            if (!body.ok) { done({ error: body.error }); return; }
            const devices = body.data.zones.flatMap((zone) => zone.devices);
            done({ device: devices.find((device) => device.name === name) || null });
          })
          .catch((error) => done({ error: String(error) }));
        """,
        name,
    )
    assert "error" not in result, f"GET api/dashboard.php failed: {result.get('error')}"
    assert result["device"] is not None, f"The server has no device named {name!r}"
    return result["device"]


def server_state(driver, name):
    return server_device(driver, name)["state"]


def try_toggle(driver, device_id, state):
    """Sends the switch request straight to the server, as this browser's user. Returns the HTTP status."""
    return driver.execute_async_script(
        """
        const [id, state, done] = arguments;
        (async () => {
          const me = await (await fetch('api/auth/me.php')).json();
          const response = await fetch(`api/devices/toggle.php?id=${id}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': me.data.csrf_token },
            body: JSON.stringify({ state }),
          });
          done(response.status);
        })().catch((error) => done(String(error)));
        """,
        device_id,
        state,
    )


# ---------- signup.html and users.html ----------

def sign_up(driver, base_url, full_name, email, password):
    driver.get(page_url(base_url, "signup.html"))
    wait(driver).until(EC.visibility_of_element_located((By.ID, "signup-form")))
    # The role choice shows only while no Super Admin exists. The seeded database has one,
    # so the new account is a User and the role field stays hidden.
    driver.find_element(By.ID, "full_name").send_keys(full_name)
    driver.find_element(By.ID, "signup-email").send_keys(email)
    driver.find_element(By.ID, "signup-password").send_keys(password)
    driver.find_element(By.CSS_SELECTOR, "#signup-form button[type=submit]").click()
    return wait(driver).until(EC.visibility_of_element_located((By.ID, "signup-done"))).text


def wait_for_users(driver):
    wait(driver).until(EC.url_contains("users.html"))
    # The panel opens on its overview; the accounts are loaded when the first tile has a number.
    wait(driver).until(lambda d: d.find_element(By.ID, "total-all").text.strip().isdigit())


def open_tab(driver, name):
    """Opens one tab of the account panel: approvals, reports, accounts, admins or messages."""
    tab = driver.find_element(By.ID, f"tab-{name}")
    driver.execute_script("arguments[0].scrollIntoView({block: 'center'});", tab)
    tab.click()
    wait(driver).until(EC.visibility_of_element_located((By.ID, name)))


def _row(driver, table_body, email):
    open_tab(driver, {"rows": "accounts", "pending-rows": "approvals"}[table_body])
    # Pending approvals has a column for the email; All accounts shows it under the name, before the user name.
    literal = _xpath_literal(email)
    xpath = f"//tbody[@id='{table_body}']/tr[td[starts-with(normalize-space(.), {literal})] or td//span[starts-with(normalize-space(.), {literal})]]"
    return wait(driver).until(EC.presence_of_element_located((By.XPATH, xpath)))


def _press(driver, table_body, email, label, done):
    button = _row(driver, table_body, email).find_element(By.XPATH, f".//button[normalize-space(.)={_xpath_literal(label)}]")
    driver.execute_script("arguments[0].scrollIntoView({block: 'center'});", button)
    button.click()
    if label == "Deactivate":  # asks first: the person is signed out at once
        wait(driver).until(EC.element_to_be_clickable((By.ID, "confirm-yes"))).click()
    wait(driver).until(lambda d: d.find_element(By.ID, "message").text.strip().endswith(f"was {done}."))


def user_status(driver, email):
    return _row(driver, "rows", email).find_element(By.XPATH, "td[3]").text.strip()


def approve_user(driver, email):
    """Approves an account in the Pending approvals table."""
    _press(driver, "pending-rows", email, "Approve", "approved")


def press_user_action(driver, email, label):
    """Presses Deactivate or Reactivate in the All accounts table and waits for the confirmation."""
    _press(driver, "rows", email, label, {"Deactivate": "deactivated", "Reactivate": "reactivated"}[label])
