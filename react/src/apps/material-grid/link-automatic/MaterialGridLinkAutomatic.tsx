import * as React from "react";
import MaterialGrid from "../../../components/material-grid/MaterialGrid";
import MaterialGridSkeleton from "../../../components/material-grid/MaterialGridSkeleton";
import {
  CsHoldingsStatusEnum,
  useComplexSearchWithPaginationQuery
} from "../../../core/dbc-gateway/generated/graphql";
import useGetSearchBranches from "../../../core/utils/branches";
import { getQueryParams } from "../../../core/utils/helpers/url";
<<<<<<< HEAD
import { useText } from "../../../core/utils/text";
import { useConfig } from "../../../core/utils/config";
=======
>>>>>>> 2026.48.0
import { WorkId } from "../../../core/utils/types/ids";
import { commaSeparatedStringToArray } from "../../advanced-search/helpers";
import {
  advancedSortMap,
  AdvancedSortMapStrings
} from "../../advanced-search/types";

export type MaterialGridLinkAutomaticProps = {
  link: URL;
  title?: string;
  description?: string;
  requestedAmount: number;
  useShowAllButton?: boolean;
};

const MaterialGridLinkAutomatic: React.FC<MaterialGridLinkAutomaticProps> = ({
  link,
  title,
  description,
  requestedAmount,
  useShowAllButton
}) => {
<<<<<<< HEAD
  const t = useText();
  const buttonText = t("buttonText");
  const config = useConfig();
  const buttonLink = config("showAllLinkConfig");
=======
>>>>>>> 2026.48.0
  const cleanBranches = useGetSearchBranches();
  const { advancedSearchCql, location, sublocation, onshelf, sort } =
    getQueryParams(link);

  const { data, isLoading } = useComplexSearchWithPaginationQuery(
    {
      cql: advancedSearchCql,
      offset: 0,
      limit: requestedAmount,
      filters: {
        branchId: cleanBranches,
        ...(location
          ? { location: commaSeparatedStringToArray(location) }
          : {}),
        ...(sublocation
          ? { sublocation: commaSeparatedStringToArray(sublocation) }
          : {}),
        ...(onshelf === "true"
          ? { status: [CsHoldingsStatusEnum.Onshelf] }
          : {})
      },
      ...(sort ? { sort: advancedSortMap[sort as AdvancedSortMapStrings] } : {})
    },
    {
      enabled: !!advancedSearchCql
    }
  );

  if (isLoading || !data) {
    return <MaterialGridSkeleton title={title} />;
  }

  const resultWorks = data.complexSearch.works;
  const materials = resultWorks.map((work) => {
    return {
      wid: work.workId as WorkId
    };
  });

  return (
    <>
      <MaterialGrid
        title={title}
        materials={materials}
        description={description}
<<<<<<< HEAD
        buttonText={buttonText}
        buttonLink={buttonLink}
=======
        useShowAllButton={useShowAllButton}
        initialMaximumDisplay={useShowAllButton ? undefined : materials.length}
>>>>>>> 2026.48.0
      />
    </>
  );
};
export default MaterialGridLinkAutomatic;
