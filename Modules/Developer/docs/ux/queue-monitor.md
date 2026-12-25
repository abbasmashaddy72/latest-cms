# Queue monitor

## Overview

Inspect Overview, Workload, Supervisors, Jobs, Failed and Metrics. Refresh updates the displayed evidence; viewing a job does not execute it. The separate native dashboard opens in another tab and retains its own access checks.

## Retrying a failed job

Retry is restricted to authorized operators. Investigate the cause and the job’s possible external side effects first, then retry the intended failed entry once. A retry request means work was queued again, not that it succeeded. Recheck the result before repeating; concurrent duplicate retries may be blocked.
