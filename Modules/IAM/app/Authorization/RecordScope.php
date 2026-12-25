<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

enum RecordScope: string
{
    case Self = 'self';
    case DirectReports = 'direct_reports';
    case Descendants = 'descendants';
    case Department = 'department';
    case DepartmentDescendants = 'department_descendants';
    case SelectedDepartments = 'selected_departments';
    case Branch = 'branch';
    case Tenant = 'tenant';
    case All = 'all';
}
