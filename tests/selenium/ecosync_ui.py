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

ROLE_NAMES = {"SUPER_ADMIN": "Super Admin", "ADMIN": "User"}
SAFETY_REFUSAL = "Safety-critical devices can only be switched off by the Super Admin"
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
    """Logs in through the form and waits for the dashboard to show who is logged in.

    SCRUM-112: the first login of an account with no place of its own opens the set-up
    wizard (setup.html); this helper presses "Skip for now" there to reach the dashboard.
    """
    open_login(driver, base_url)
    submit_login(driver, email, password)
    wait(driver).until(lambda d: "dashboard.html" in d.current_url or "setup.html" in d.current_url)
    if "setup.html" in driver.current_url:
        wait(driver).until(EC.element_to_be_clickable((By.ID, "skip"))).click()
    wait_for_dashboard(driver)


def wait_for_dashboard(driver):
    wait(driver).until(EC.url_contains("dashboard.html"))
    wait(driver).until(lambda d: d.find_element(By.ID, "role").text.strip() != "")
    # The zone cards come from GET api/dashboard.php right after the role is set.
    wait(driver).until(lambda d: len(d.find_elements(By.CSS_SELECTOR, "#zones li.device")) > 0)


def log_out_from_header(driver):
    """Uses the Sign out button that the dashboard and users pages share."""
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


# ---------- signup.html and users.html ----------

def sign_up(driver, base_url, full_name, email, password):
    driver.get(page_url(base_url, "signup.html"))
    wait(driver).until(EC.visibility_of_element_located((By.ID, "signup-form")))
    # The role choice shows only while no Super Admin exists. The seeded database has one,
    # so the new account is an Admin/Operator and the role field stays hidden.
    driver.find_element(By.ID, "full_name").send_keys(full_name)
    driver.find_element(By.ID, "signup-email").send_keys(email)
    driver.find_element(By.ID, "signup-password").send_keys(password)
    driver.find_element(By.CSS_SELECTOR, "#signup-form button[type=submit]").click()
    return visible_message(driver)


def open_users(driver, base_url):
    driver.get(page_url(base_url, "users.html"))
    wait(driver).until(EC.visibility_of_element_located((By.ID, "table")))


def user_row(driver, email):
    xpath = f"//tbody[@id='rows']/tr[td[2][normalize-space(.)={_xpath_literal(email)}]]"
    return wait(driver).until(EC.presence_of_element_located((By.XPATH, xpath)))


def user_status(driver, email):
    return user_row(driver, email).find_element(By.XPATH, "td[4]").text.strip()


def press_user_action(driver, email, label):
    """Presses Approve, Deactivate or Reactivate on one row and waits for the confirmation."""
    button = user_row(driver, email).find_element(By.XPATH, f"td[6]//button[normalize-space(.)={_xpath_literal(label)}]")
    button.click()
    done = {"Approve": "approved", "Deactivate": "deactivated", "Reactivate": "reactivated"}[label]
    wait(driver).until(lambda d: d.find_element(By.ID, "message").text.strip().endswith(f"was {done}."))
