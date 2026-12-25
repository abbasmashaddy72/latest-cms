# Roles and permissions

## Overview

Roles group the actions users may perform in the current workspace. They do not enable a disabled module or add a module to a plan. Permission choices are limited by the current panel, tenant and your grant authority. Protected roles can have additional restrictions.

## Listing

Locate an existing role by name and review its guard and permission count. A count does not explain which operations are granted; open the permitted View action to inspect the choices. Check which users depend on a role before changing or removing it.

## Creating

Enter the required Role name. The Guard is supplied by the current workspace and is read-only. Review the permission tabs and choose only the operations needed for the role. Resources, pages, widgets and custom capabilities have different purposes. Select all affects the currently available grantable choices; it is not a substitute for reviewing them. Save, then review the resulting role and test the intended access with an authorized fixture account.

## Viewing

Review the actual permission selections rather than inferring access from the role name. A user’s other roles and record/organization scope can also affect the result. A missing capability can reflect a disabled module or an intentionally unavailable permission.

## Editing

Change only the intended role’s offered permission choices, then save and review the result. Your own authority and protected-role rules still apply. A rejected grant needs an authorized administrator’s review; do not attempt to create a similarly named privileged role as a workaround. Before using an offered delete action, review the impact on users relying on this role.
