# Whitelisted IP addresses

## Overview

This central security list affects request admission. Verify the intended address and impact before changing it, especially if it is used for your own administrative access.

## Listing

Search for the existing IP and review the recorded reason and dates. A successful login or a failed request can also depend on other controls, so a list row alone does not explain every access result.

## Creating

Enter the required IP address and an optional Reason. The allowlist is global and has no tenant selector in this form. It can override an active IP blacklist entry, so review the impact before adding an exemption. It does not bypass ordinary authentication, permissions, rate limiting or unsafe-path rejection.

Review the intended change before using the available create action. Do not add an overly broad exemption merely to work around an unexplained error.

## Editing

Use Edit when authorized, review the same address/scope fields and save. Deleting an entry is a separate operation: review its effect before confirmation and check the actual access result through an authorized test. Cancel leaves the record unchanged.
