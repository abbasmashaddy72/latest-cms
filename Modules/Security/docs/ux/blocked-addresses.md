# Blacklisted IP addresses

## Overview

This central security list affects request admission. Verify the intended address and impact before changing it, especially if it is used for your own administrative access.

## Listing

Search for the existing IP and review the recorded reason and dates. A successful login or a failed request can also depend on other controls, so a list row alone does not explain every access result.

## Creating

Enter the required IP address and blacklist date/time. Review the optional Tenant, URL, Reason and Expiry. A blank tenant makes the entry global; a tenant selection applies to that tenant in addition to any global restrictions. The URL is recorded context and does not narrow enforcement to that path. An expired entry is not an active block, even if its historical row remains.

Review the intended change before using the available create action. Do not add an overly broad exemption merely to work around an unexplained error.

## Editing

Use Edit when authorized, review the same address/scope fields and save. Deleting an entry is a separate operation: review its effect before confirmation and check the actual access result through an authorized test. Cancel leaves the record unchanged.
